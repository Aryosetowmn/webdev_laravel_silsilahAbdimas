<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parent_child_relations')) {
            return;
        }

        if (! Schema::hasColumn('parent_child_relations', 'is_biological')) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->boolean('is_biological')->default(true)->after('marriage_id');
            });
        }

        if (Schema::hasColumn('parent_child_relations', 'relationship_type')) {
            DB::table('parent_child_relations')
                ->where('relationship_type', 'adopted')
                ->update(['is_biological' => false]);

            DB::table('parent_child_relations')
                ->where('relationship_type', 'biological')
                ->orWhereNull('relationship_type')
                ->update(['is_biological' => true]);

            try {
                DB::statement('DROP INDEX IF EXISTS parent_child_relations_relationship_type_index');
            } catch (\Throwable $e) {
                // Ignore if index drop not supported or index missing
            }

            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->dropColumn('relationship_type');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('parent_child_relations')) {
            return;
        }

        if (! Schema::hasColumn('parent_child_relations', 'relationship_type')) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->string('relationship_type')->nullable()->after('marriage_id');
            });

            DB::table('parent_child_relations')
                ->where('is_biological', true)
                ->update(['relationship_type' => 'biological']);

            DB::table('parent_child_relations')
                ->where('is_biological', false)
                ->update(['relationship_type' => 'adopted']);
        }

        if (Schema::hasColumn('parent_child_relations', 'is_biological')) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->dropColumn('is_biological');
            });
        }
    }
};
