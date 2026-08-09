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
                $fallbackQuery = DB::table('marriages')
                    ->where('member_id', $parentId);
                if (Schema::hasColumn('marriages', 'source')) {
                    $fallbackQuery->where('source', 'legacy_unresolved');
                }
                $fallbackMarriage = $fallbackQuery->lockForUpdate()->first();

                if ($fallbackMarriage === null) {
                    $nextMarriageOrder = (int) DB::table('marriages')
                        ->where('member_id', $parentId)
                        ->lockForUpdate()
                        ->max('marriage_order') + 1;
                    $parentSourcePage = Schema::hasColumn('users', 'source_page')
                        ? DB::table('users')->where('user_id', $parentId)->value('source_page')
                        : null;
                    $timestamp = now();
                    $insertData = [
                        'member_id' => $parentId,
                        'spouse_id' => null,
                        'marriage_order' => $nextMarriageOrder,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                    if (Schema::hasColumn('marriages', 'verification_status')) {
                        $insertData['verification_status'] = 'needs_review';
                    }
                    if (Schema::hasColumn('marriages', 'source_page')) {
                        $insertData['source_page'] = $parentSourcePage;
                    }
                    if (Schema::hasColumn('marriages', 'source')) {
                        $insertData['source'] = 'legacy_unresolved';
                    }
                    $marriageId = DB::table('marriages')->insertGetId($insertData, 'marriage_id');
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
                    $relationUpdates = [
                        'marriage_id' => $marriageId,
                        'child_order' => $childOrder,
                        'updated_at' => now(),
                    ];
                    if (Schema::hasColumn('parent_child_relations', 'verification_status')) {
                        $relationUpdates['verification_status'] = 'needs_review';
                    }
                    DB::table('parent_child_relations')
                        ->where('id', $relation->id)
                        ->update($relationUpdates);

                    $userUpdates = [
                        'parent_marriage_id' => $marriageId,
                        'child_order' => $childOrder,
                        'updated_at' => now(),
                    ];
                    if (Schema::hasColumn('users', 'verification_status')) {
                        $userUpdates['verification_status'] = 'needs_review';
                    }
                    DB::table('users')
                        ->where('user_id', $relation->child_id)
                        ->update($userUpdates);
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
