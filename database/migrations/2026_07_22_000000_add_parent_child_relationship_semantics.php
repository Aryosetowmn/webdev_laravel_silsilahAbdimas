<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINEAGE_UNIQUE_INDEX = 'parent_child_relations_parent_lineage_unique';

    private const RELATIONSHIP_TYPE_INDEX = 'parent_child_relations_relationship_type_index';

    private const MAX_LINEAGE_ORDER = 4294967295;

    public function up(): void
    {
        if (! Schema::hasTable('parent_child_relations')) {
            return;
        }

        $this->assertNoDuplicateFamilyTreeIds();
        $this->addRelationshipColumns();
        $this->allowRelationsWithoutMarriage();
        $this->backfillLineageOrders();
        $this->assertValidKnownRelationshipRows();
        $this->addRelationshipIndexes();
        $this->ensureFamilyTreeIdUniqueIndex();
    }

    public function down(): void
    {
        // These columns become canonical family-source data once populated.
        // A rollback must not discard relationship meaning or lineage order.
    }

    private function addRelationshipColumns(): void
    {
        $addRelationshipType = ! Schema::hasColumn(
            'parent_child_relations',
            'relationship_type'
        );
        $addLineageOrder = ! Schema::hasColumn(
            'parent_child_relations',
            'lineage_order'
        );

        if (! $addRelationshipType && ! $addLineageOrder) {
            return;
        }

        Schema::table('parent_child_relations', function (Blueprint $table) use (
            $addRelationshipType,
            $addLineageOrder
        ) {
            if ($addRelationshipType) {
                // Nullable without a default is intentional: the legacy
                // schema contains no trustworthy adoption metadata.
                $table->string('relationship_type', 16)
                    ->nullable()
                    ->after('marriage_id');
            }

            if ($addLineageOrder) {
                $table->unsignedInteger('lineage_order')
                    ->nullable()
                    ->after('relationship_type');
            }
        });
    }

    private function allowRelationsWithoutMarriage(): void
    {
        if (
            ! Schema::hasColumn('parent_child_relations', 'marriage_id')
            || ! Schema::hasColumn('parent_child_relations', 'child_order')
        ) {
            throw new \RuntimeException(
                'parent_child_relations must contain marriage_id and child_order.'
            );
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->assertSqliteRelationshipColumnsAreNullable();

            return;
        }

        if ($driver !== 'mysql') {
            throw new \RuntimeException(
                "Unsupported database driver for relationship nullability migration: {$driver}."
            );
        }

        $database = DB::getDatabaseName();
        $currentForeignKey = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', 'parent_child_relations')
            ->where('COLUMN_NAME', 'marriage_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');

        if (
            $currentForeignKey !== null
            && preg_match('/^[A-Za-z0-9_]+$/', (string) $currentForeignKey) !== 1
        ) {
            throw new \RuntimeException('Unexpected marriage foreign-key name.');
        }

        $replacementForeignKey = $currentForeignKey ===
            'parent_child_relations_marriage_nullable_foreign'
            ? 'parent_child_relations_marriage_nullable_v2_foreign'
            : 'parent_child_relations_marriage_nullable_foreign';
        $clauses = [];

        if ($currentForeignKey !== null) {
            $clauses[] = sprintf('DROP FOREIGN KEY `%s`', $currentForeignKey);
        }

        $clauses[] = 'MODIFY `marriage_id` BIGINT UNSIGNED NULL';
        $clauses[] = 'MODIFY `child_order` SMALLINT UNSIGNED NULL';
        $clauses[] = sprintf(
            'ADD CONSTRAINT `%s` FOREIGN KEY (`marriage_id`) REFERENCES `marriages` (`marriage_id`) ON DELETE RESTRICT',
            $replacementForeignKey
        );

        DB::statement(
            'ALTER TABLE `parent_child_relations` '.implode(', ', $clauses)
        );
    }

    private function assertSqliteRelationshipColumnsAreNullable(): void
    {
        $columns = collect(DB::select("PRAGMA table_info('parent_child_relations')"))
            ->keyBy(fn ($column) => (string) $column->name);

        foreach (['marriage_id', 'child_order'] as $columnName) {
            $column = $columns->get($columnName);

            if ($column === null || (int) $column->notnull === 1) {
                throw new \RuntimeException(
                    "SQLite column parent_child_relations.{$columnName} must already be nullable."
                );
            }
        }
    }

    private function backfillLineageOrders(): void
    {
        $nitColumn = Schema::hasColumn('users', 'nit') ? 'nit' : (Schema::hasColumn('users', 'legacy_family_tree_id') ? 'legacy_family_tree_id' : null);
        if (
            ! Schema::hasTable('users')
            || ! $nitColumn
            || ! Schema::hasColumn('parent_child_relations', 'lineage_order')
        ) {
            return;
        }

        DB::transaction(function () use ($nitColumn): void {
            $nitsByUserId = DB::table('users')
                ->select(['user_id', $nitColumn])
                ->get()
                ->mapWithKeys(fn ($user) => [
                    (int) $user->user_id => $this->nullableString(
                        $user->{$nitColumn}
                    ),
                ]);
            $relations = DB::table('parent_child_relations as relations')
                ->leftJoin(
                    'marriages',
                    'marriages.marriage_id',
                    '=',
                    'relations.marriage_id'
                )
                ->select([
                    'relations.id',
                    'relations.parent_id',
                    'relations.child_id',
                    'relations.marriage_id',
                    'relations.child_order',
                    'relations.lineage_order',
                    'marriages.marriage_order',
                ])
                ->orderBy('relations.parent_id')
                ->orderByRaw(
                    'CASE WHEN relations.marriage_id IS NULL THEN 1 ELSE 0 END'
                )
                ->orderBy('marriages.marriage_order')
                ->orderByRaw(
                    'CASE WHEN relations.child_order IS NULL THEN 1 ELSE 0 END'
                )
                ->orderBy('relations.child_order')
                ->orderBy('relations.id')
                ->get()
                ->groupBy(fn ($relation) => (int) $relation->parent_id);

            foreach ($relations as $parentId => $parentRelations) {
                $this->backfillParentLineageOrders(
                    (int) $parentId,
                    $parentRelations->values(),
                    $nitsByUserId
                );
            }

            // The old schema could not distinguish biological from adopted
            // relations. Surface that ambiguity for curator review instead of
            // silently asserting that every existing relation is biological.
            if (Schema::hasColumn('parent_child_relations', 'verification_status')) {
                DB::table('parent_child_relations')
                    ->whereNull('relationship_type')
                    ->update([
                        'verification_status' => 'needs_review',
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    private function backfillParentLineageOrders(
        int $parentId,
        Collection $relations,
        Collection $nitsByUserId
    ): void {
        $usedOrders = [];
        $pending = collect();

        foreach ($relations as $relation) {
            if ($relation->lineage_order === null) {
                $pending->push($relation);

                continue;
            }

            $order = (int) $relation->lineage_order;
            if ($order < 1 || isset($usedOrders[$order])) {
                throw new \RuntimeException(
                    "Invalid or duplicate lineage_order for parent {$parentId}."
                );
            }

            $nitOrder = $this->lineageOrderFromNits(
                $nitsByUserId->get($parentId),
                $nitsByUserId->get((int) $relation->child_id)
            );
            if ($nitOrder !== null && $nitOrder !== $order) {
                throw new \RuntimeException(
                    "NIT-lineage mismatch for parent {$parentId}, relation {$relation->id}."
                );
            }

            $usedOrders[$order] = (int) $relation->id;
        }

        $candidateBuckets = [];
        foreach ($pending as $relation) {
            $candidate = $this->lineageOrderFromNits(
                $nitsByUserId->get($parentId),
                $nitsByUserId->get((int) $relation->child_id)
            );

            if ($candidate !== null) {
                $candidateBuckets[$candidate][] = $relation;
            }
        }

        $assignments = [];
        $fallbackRelationIds = [];
        foreach ($pending as $relation) {
            $relationId = (int) $relation->id;
            $candidate = $this->lineageOrderFromNits(
                $nitsByUserId->get($parentId),
                $nitsByUserId->get((int) $relation->child_id)
            );

            if (
                $candidate !== null
                && count($candidateBuckets[$candidate] ?? []) === 1
                && ! isset($usedOrders[$candidate])
            ) {
                $assignments[$relationId] = $candidate;
                $usedOrders[$candidate] = $relationId;

                continue;
            }

            $fallbackRelationIds[] = $relationId;
        }

        $nextOrder = $usedOrders === [] ? 1 : max(array_keys($usedOrders)) + 1;
        foreach ($fallbackRelationIds as $relationId) {
            while (isset($usedOrders[$nextOrder])) {
                $nextOrder++;
            }

            if ($nextOrder > self::MAX_LINEAGE_ORDER) {
                throw new \RuntimeException(
                    "lineage_order exceeds the supported range for parent {$parentId}."
                );
            }

            $assignments[$relationId] = $nextOrder;
            $usedOrders[$nextOrder] = $relationId;
            $nextOrder++;
        }

        foreach ($assignments as $relationId => $lineageOrder) {
            DB::table('parent_child_relations')
                ->where('id', $relationId)
                ->whereNull('lineage_order')
                ->update([
                    'lineage_order' => $lineageOrder,
                    'updated_at' => now(),
                ]);
        }
    }

    private function lineageOrderFromNits(?string $parentNit, ?string $childNit): ?int
    {
        if ($parentNit === null || $childNit === null) {
            return null;
        }

        $matched = preg_match(
            '/^'.preg_quote($parentNit, '/').'\.([1-9][0-9]*)$/D',
            $childNit,
            $matches
        );

        if ($matched !== 1) {
            return null;
        }

        $order = filter_var(
            $matches[1],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => self::MAX_LINEAGE_ORDER,
                ],
            ]
        );

        return $order === false ? null : (int) $order;
    }

    private function addRelationshipIndexes(): void
    {
        $hasNullLineageOrder = DB::table('parent_child_relations')
            ->whereNull('lineage_order')
            ->exists();
        $hasInvalidLineageOrder = DB::table('parent_child_relations')
            ->where(function ($query) {
                $query->where('lineage_order', '<', 1)
                    ->orWhere('lineage_order', '>', self::MAX_LINEAGE_ORDER);
            })
            ->exists();
        $hasDuplicateLineageOrder = DB::table('parent_child_relations')
            ->select(['parent_id', 'lineage_order'])
            ->groupBy('parent_id', 'lineage_order')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (
            $hasNullLineageOrder
            || $hasInvalidLineageOrder
            || $hasDuplicateLineageOrder
        ) {
            throw new \RuntimeException(
                'Cannot add lineage constraint while invalid lineage_order values remain.'
            );
        }

        if (! $this->indexExists(self::LINEAGE_UNIQUE_INDEX)) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->unique(
                    ['parent_id', 'lineage_order'],
                    self::LINEAGE_UNIQUE_INDEX
                );
            });
        }

        if (! $this->indexExists(self::RELATIONSHIP_TYPE_INDEX)) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->index(
                    'relationship_type',
                    self::RELATIONSHIP_TYPE_INDEX
                );
            });
        }
    }

    private function assertValidKnownRelationshipRows(): void
    {
        if (! Schema::hasColumn('parent_child_relations', 'relationship_type')) {
            if (! Schema::hasColumn('parent_child_relations', 'is_biological')) {
                return;
            }

            $biologicalWithoutMarriageExists = DB::table('parent_child_relations')
                ->where('is_biological', true)
                ->where(function ($query) {
                    $query->whereNull('marriage_id')
                        ->orWhereNull('child_order');
                })
                ->exists();
            $inconsistentAdoptionContextExists = DB::table('parent_child_relations')
                ->where('is_biological', false)
                ->where(function ($query) {
                    $query->where(function ($query) {
                        $query->whereNull('marriage_id')
                            ->whereNotNull('child_order');
                    })->orWhere(function ($query) {
                        $query->whereNotNull('marriage_id')
                            ->whereNull('child_order');
                    });
                })
                ->exists();

            if ($biologicalWithoutMarriageExists || $inconsistentAdoptionContextExists) {
                throw new \RuntimeException(
                    'Known parent-child relationship rows violate the supported relationship invariants.'
                );
            }

            return;
        }

        $allowedTypes = ['biological', 'adopted'];
        $invalidTypeExists = DB::table('parent_child_relations')
            ->whereNotNull('relationship_type')
            ->distinct()
            ->pluck('relationship_type')
            ->contains(
                fn ($type) => ! in_array((string) $type, $allowedTypes, true)
            );
        $biologicalWithoutMarriageExists = DB::table('parent_child_relations')
            ->where('relationship_type', 'biological')
            ->where(function ($query) {
                $query->whereNull('marriage_id')
                    ->orWhereNull('child_order');
            })
            ->exists();
        $inconsistentAdoptionContextExists = DB::table('parent_child_relations')
            ->where('relationship_type', 'adopted')
            ->where(function ($query) {
                $query->where(function ($query) {
                    $query->whereNull('marriage_id')
                        ->whereNotNull('child_order');
                })->orWhere(function ($query) {
                    $query->whereNotNull('marriage_id')
                        ->whereNull('child_order');
                });
            })
            ->exists();

        if (
            $invalidTypeExists
            || $biologicalWithoutMarriageExists
            || $inconsistentAdoptionContextExists
        ) {
            throw new \RuntimeException(
                'Known parent-child relationship rows violate the supported relationship invariants.'
            );
        }
    }

    private function indexExists(string $indexName): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', 'parent_child_relations')
                ->where('INDEX_NAME', $indexName)
                ->exists();
        }

        if (DB::getDriverName() === 'sqlite') {
            return collect(
                DB::select("PRAGMA index_list('parent_child_relations')")
            )->contains(
                fn ($index) => (string) $index->name === $indexName
            );
        }

        return false;
    }

    private function assertNoDuplicateFamilyTreeIds(): void
    {
        if (
            ! Schema::hasTable('users')
            || ! Schema::hasColumn('users', 'family_tree_id')
        ) {
            return;
        }

        $duplicate = DB::table('users')
            ->whereNotNull('family_tree_id')
            ->select('family_tree_id')
            ->groupBy('family_tree_id')
            ->havingRaw('COUNT(*) > 1')
            ->value('family_tree_id');

        if ($duplicate !== null) {
            throw new \RuntimeException(
                'Cannot enforce users.family_tree_id uniqueness while duplicate values remain.'
            );
        }
    }

    private function ensureFamilyTreeIdUniqueIndex(): void
    {
        if (
            ! Schema::hasTable('users')
            || ! Schema::hasColumn('users', 'family_tree_id')
            || $this->hasUniqueFamilyTreeIdIndex()
        ) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique(
                'family_tree_id',
                'users_family_tree_id_unique_v2'
            );
        });
    }

    private function hasUniqueFamilyTreeIdIndex(): bool
    {
        if (DB::getDriverName() === 'mysql') {
            $indexes = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', 'users')
                ->select(['INDEX_NAME', 'NON_UNIQUE', 'SEQ_IN_INDEX', 'COLUMN_NAME', 'SUB_PART'])
                ->orderBy('INDEX_NAME')
                ->orderBy('SEQ_IN_INDEX')
                ->get()
                ->groupBy('INDEX_NAME');

            return $indexes->contains(function (Collection $columns): bool {
                return (int) $columns->first()->NON_UNIQUE === 0
                    && $columns->pluck('COLUMN_NAME')->all() === ['family_tree_id']
                    && $columns->first()->SUB_PART === null;
            });
        }

        if (DB::getDriverName() === 'sqlite') {
            foreach (DB::select("PRAGMA index_list('users')") as $index) {
                if ((int) $index->unique !== 1) {
                    continue;
                }

                $indexName = str_replace("'", "''", (string) $index->name);
                $columns = collect(
                    DB::select("PRAGMA index_info('{$indexName}')")
                )->pluck('name')->map(fn ($column) => (string) $column)->all();

                if ($columns === ['family_tree_id']) {
                    return true;
                }
            }
        }

        return false;
    }

    private function nullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
};
