<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('users')
            || ! Schema::hasTable('marriages')
            || ! Schema::hasTable('parent_child_relations')
        ) {
            return;
        }

        DB::transaction(function () {
            $relationsByParent = DB::table('parent_child_relations')
                ->whereNull('marriage_id')
                ->orderBy('parent_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->groupBy('parent_id');

            foreach ($relationsByParent as $parentId => $relations) {
                $parentId = (int) $parentId;
                $fallbackMarriage = DB::table('marriages')
                    ->where('member_id', $parentId)
                    ->where('source', 'legacy_unresolved')
                    ->lockForUpdate()
                    ->first();

                if ($fallbackMarriage === null) {
                    $nextMarriageOrder = (int) DB::table('marriages')
                        ->where('member_id', $parentId)
                        ->lockForUpdate()
                        ->max('marriage_order') + 1;
                    $parentSourcePage = DB::table('users')
                        ->where('user_id', $parentId)
                        ->value('source_page');
                    $timestamp = now();
                    $marriageId = DB::table('marriages')->insertGetId([
                        'member_id' => $parentId,
                        'spouse_id' => null,
                        'marriage_order' => $nextMarriageOrder,
                        'source_page' => $parentSourcePage,
                        'source' => 'legacy_unresolved',
                        'verification_status' => 'needs_review',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ], 'marriage_id');
                } else {
                    $marriageId = (int) $fallbackMarriage->marriage_id;
                }

                $existingChildOrder = (int) DB::table('parent_child_relations')
                    ->where('marriage_id', $marriageId)
                    ->max('child_order');

                $orderedRelations = $relations
                    ->sort(function ($left, $right) {
                        $leftOrder = (int) $left->child_order > 0
                            ? (int) $left->child_order
                            : PHP_INT_MAX;
                        $rightOrder = (int) $right->child_order > 0
                            ? (int) $right->child_order
                            : PHP_INT_MAX;

                        return $leftOrder === $rightOrder
                            ? (int) $left->id <=> (int) $right->id
                            : $leftOrder <=> $rightOrder;
                    })
                    ->values();

                foreach ($orderedRelations as $index => $relation) {
                    $childOrder = $existingChildOrder + $index + 1;
                    DB::table('parent_child_relations')
                        ->where('id', $relation->id)
                        ->update([
                            'marriage_id' => $marriageId,
                            'child_order' => $childOrder,
                            'verification_status' => 'needs_review',
                            'updated_at' => now(),
                        ]);
                    DB::table('users')
                        ->where('user_id', $relation->child_id)
                        ->update([
                            'parent_marriage_id' => $marriageId,
                            'child_order' => $childOrder,
                            'verification_status' => 'needs_review',
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Unresolved marriages expose ambiguity instead of hiding children.
        // Never remove or detach them automatically during rollback.
    }
};
