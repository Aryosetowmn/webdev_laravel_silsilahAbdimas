<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parent_child_relations')) {
            return;
        }

        $hasInvalidRows = DB::table('parent_child_relations')
            ->where(function ($query) {
                $query->whereNull('marriage_id')
                    ->orWhereNull('child_order')
                    ->orWhere('child_order', '<', 1);
            })
            ->exists();

        if ($hasInvalidRows) {
            throw new \RuntimeException(
                'Cannot enforce parent-child invariants: unresolved marriage_id or child_order remains.'
            );
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $database = DB::getDatabaseName();
        $currentForeignKey = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'parent_child_relations')
            ->where('COLUMN_NAME', 'marriage_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');

        if ($currentForeignKey !== null && ! preg_match('/^[A-Za-z0-9_]+$/', $currentForeignKey)) {
            throw new \RuntimeException('Unexpected marriage foreign-key name.');
        }

        $replacementForeignKey = $currentForeignKey === 'parent_child_relations_marriage_required_foreign'
            ? 'parent_child_relations_marriage_required_v2_foreign'
            : 'parent_child_relations_marriage_required_foreign';
        $clauses = [];

        if ($currentForeignKey !== null) {
            $clauses[] = sprintf('DROP FOREIGN KEY `%s`', $currentForeignKey);
        }

        $clauses[] = 'MODIFY `marriage_id` BIGINT UNSIGNED NOT NULL';
        $clauses[] = 'MODIFY `child_order` SMALLINT UNSIGNED NOT NULL';
        $clauses[] = sprintf(
            'ADD CONSTRAINT `%s` FOREIGN KEY (`marriage_id`) REFERENCES `marriages` (`marriage_id`) ON DELETE RESTRICT',
            $replacementForeignKey
        );

        $positiveOrderConstraint = 'parent_child_relations_child_order_positive';
        $hasPositiveOrderConstraint = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', $database)
            ->where('TABLE_NAME', 'parent_child_relations')
            ->where('CONSTRAINT_NAME', $positiveOrderConstraint)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->exists();

        if (! $hasPositiveOrderConstraint) {
            $clauses[] = sprintf(
                'ADD CONSTRAINT `%s` CHECK (`child_order` > 0)',
                $positiveOrderConstraint
            );
        }

        DB::statement('ALTER TABLE `parent_child_relations` '.implode(', ', $clauses));
    }

    public function down(): void
    {
        // These constraints encode core data invariants and intentionally stay
        // in place so rollback cannot reintroduce ambiguous child relations.
    }
};
