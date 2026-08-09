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
            || ! Schema::hasColumn('users', 'family_tree_id')
        ) {
            return;
        }

        $nitColumn = Schema::hasColumn('users', 'nit') ? 'nit' : (Schema::hasColumn('users', 'legacy_family_tree_id') ? 'legacy_family_tree_id' : null);
        if (! $nitColumn) {
            return;
        }

        // Only the legacy-main upgrade path has an empty normalized marriage
        // table. If marriages already exist, family_tree_id may already be a
        // technical projection and must never be copied back into NIT.
        if (Schema::hasTable('marriages') && DB::table('marriages')->exists()) {
            return;
        }

        $candidates = DB::table('users')
            ->whereNull($nitColumn)
            ->whereNotNull('family_tree_id');

        if (Schema::hasColumn('users', 'is_family_member')) {
            $candidates->where('is_family_member', true);
        }

        $uniqueCandidateIds = $candidates
            ->select('family_tree_id')
            ->groupBy('family_tree_id')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('family_tree_id');

        if ($uniqueCandidateIds->isEmpty()) {
            return;
        }

        $occupiedNit = DB::table('users')
            ->whereNotNull($nitColumn)
            ->pluck($nitColumn)
            ->flip();

        $safeIds = $uniqueCandidateIds
            ->reject(fn ($familyTreeId) => $occupiedNit->has((string) $familyTreeId));

        foreach ($safeIds->chunk(500) as $familyTreeIds) {
            $query = DB::table('users')
                ->whereNull($nitColumn)
                ->whereIn('family_tree_id', $familyTreeIds);

            if (Schema::hasColumn('users', 'is_family_member')) {
                $query->where('is_family_member', true);
            }

            $updates = [
                $nitColumn => DB::raw('family_tree_id'),
            ];
            if (Schema::hasColumn('users', 'verification_status')) {
                $updates['verification_status'] = 'needs_review';
            }

            $query->update($updates);

            if (
                Schema::hasTable('parent_child_relations')
                && Schema::hasColumn('parent_child_relations', 'verification_status')
            ) {
                $childQuery = DB::table('users')
                    ->whereIn('family_tree_id', $familyTreeIds);
                if (Schema::hasColumn('users', 'is_family_member')) {
                    $childQuery->where('is_family_member', true);
                }
                $childIds = $childQuery->pluck('user_id');

                DB::table('parent_child_relations')
                    ->whereIn('child_id', $childIds)
                    ->update(['verification_status' => 'needs_review']);
            }
        }
    }

    public function down(): void
    {
        // NIT identity cannot be safely distinguished from curator-entered
        // values after the migration, so rollback never clears it.
    }
};
