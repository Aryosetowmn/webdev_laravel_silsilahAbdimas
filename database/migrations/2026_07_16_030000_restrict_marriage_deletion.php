<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceDeleteRule('RESTRICT');
    }

    public function down(): void
    {
        // Keep RESTRICT so rollback cannot orphan existing child relations.
    }

    private function replaceDeleteRule(string $deleteRule): void
    {
        if (
            DB::getDriverName() !== 'mysql'
            || ! Schema::hasTable('parent_child_relations')
            || ! Schema::hasColumn('parent_child_relations', 'marriage_id')
        ) {
            return;
        }

        $database = DB::getDatabaseName();
        $constraint = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'parent_child_relations')
            ->where('COLUMN_NAME', 'marriage_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');

        if ($constraint === null || ! preg_match('/^[A-Za-z0-9_]+$/', $constraint)) {
            return;
        }

        $currentRule = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', $database)
            ->where('TABLE_NAME', 'parent_child_relations')
            ->where('CONSTRAINT_NAME', $constraint)
            ->value('DELETE_RULE');

        if (strtoupper((string) $currentRule) === $deleteRule) {
            return;
        }

        $replacementConstraint = $deleteRule === 'RESTRICT'
            ? 'parent_child_relations_marriage_id_restrict_foreign'
            : 'parent_child_relations_marriage_id_set_null_foreign';

        DB::statement(sprintf(
            'ALTER TABLE `parent_child_relations` DROP FOREIGN KEY `%s`, ADD CONSTRAINT `%s` FOREIGN KEY (`marriage_id`) REFERENCES `marriages` (`marriage_id`) ON DELETE %s',
            $constraint,
            $replacementConstraint,
            $deleteRule
        ));
    }
};
