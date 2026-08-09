<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parent_child_relations') || ! Schema::hasColumn('parent_child_relations', 'is_biological')) {
            return;
        }

        // Update existing string values 'TRUE' / 'FALSE' to 1 / 0
        try {
            DB::table('parent_child_relations')
                ->whereRaw("UPPER(CAST(is_biological AS CHAR)) = 'TRUE'")
                ->update(['is_biological' => 1]);

            DB::table('parent_child_relations')
                ->whereRaw("UPPER(CAST(is_biological AS CHAR)) = 'FALSE'")
                ->update(['is_biological' => 0]);
        } catch (\Throwable $e) {
            // Ignore if values are already converted or query syntax differs
        }

        // Modify column type in database to TINYINT(1) boolean
        try {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->boolean('is_biological')->default(true)->change();
            });
        } catch (\Throwable $e) {
            try {
                DB::statement("ALTER TABLE parent_child_relations MODIFY is_biological TINYINT(1) NOT NULL DEFAULT 1");
            } catch (\Throwable $e2) {
                // Ignore if alter statement fails on sqlite/other drivers during testing
            }
        }
    }

    public function down(): void
    {
        // Intentionally no-op
    }
};
