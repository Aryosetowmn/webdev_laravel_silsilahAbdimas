<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'legacy_family_tree_id')) {
                $table->renameColumn('legacy_family_tree_id', 'nit');
            }

            $columnsToDrop = [];
            foreach (['source', 'source_page', 'source_notes'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $columnsToDrop[] = $col;
                }
            }

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });

        foreach (['marriages', 'parent_child_relations'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $cols = [];
                    foreach (['source', 'source_page', 'source_notes'] as $col) {
                        if (Schema::hasColumn($tableName, $col)) {
                            $cols[] = $col;
                        }
                    }
                    if ($cols !== []) {
                        $table->dropColumn($cols);
                    }
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
