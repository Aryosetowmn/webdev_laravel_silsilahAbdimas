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
            || ! Schema::hasColumn('users', 'source')
            || ! Schema::hasColumn('users', 'source_page')
            || ! Schema::hasColumn('users', 'verification_status')
        ) {
            return;
        }

        DB::table('users')
            ->whereNull('source')
            ->whereNotNull('source_page')
            ->update(['source' => 'pdf']);

        if (
            Schema::hasTable('marriages')
            && Schema::hasColumn('marriages', 'source')
            && Schema::hasColumn('marriages', 'source_page')
        ) {
            DB::table('marriages')
                ->whereNull('source')
                ->whereNotNull('source_page')
                ->update(['source' => 'pdf']);
        }

        if (! Schema::hasColumn('users', 'source_notes')) {
            return;
        }

        $reviewUserIds = DB::table('users')
            ->where(function ($query) {
                $query->where('source_notes', 'like', 'Tahun lahir di PDF berbeda:%')
                    ->orWhere('source_notes', 'like', 'NIT sumber%');
            })
            ->where(function ($query) {
                $query->whereNull('verification_status')
                    ->orWhere('verification_status', 'unverified');
            })
            ->pluck('user_id');

        foreach ($reviewUserIds->chunk(500) as $userIds) {
            DB::table('users')
                ->whereIn('user_id', $userIds)
                ->update(['verification_status' => 'needs_review']);

            if (
                Schema::hasTable('parent_child_relations')
                && Schema::hasColumn('parent_child_relations', 'verification_status')
            ) {
                DB::table('parent_child_relations')
                    ->whereIn('child_id', $userIds)
                    ->update(['verification_status' => 'needs_review']);
            }
        }
    }

    public function down(): void
    {
        // Provenance is factual metadata. Reverting it automatically could
        // overwrite curator decisions made after this migration.
    }
};
