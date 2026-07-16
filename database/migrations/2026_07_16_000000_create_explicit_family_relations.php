<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->normalizeMarriageColumnNames();
        $this->addProvenanceColumns();
        $this->createParentChildRelationsTable();
        $this->backfillParentChildRelations();
    }

    public function down(): void
    {
        // Explicit relationships and provenance are family-source data. Never
        // drop them automatically during rollback.
    }

    private function normalizeMarriageColumnNames(): void
    {
        if (! Schema::hasTable('marriages')) {
            return;
        }

        if (
            Schema::hasColumn('marriages', 'person_user_id')
            && ! Schema::hasColumn('marriages', 'member_id')
        ) {
            if (DB::getDriverName() === 'mysql') {
                // MariaDB 10.4 cannot use Laravel's native rename grammar and
                // this project does not require doctrine/dbal.
                $this->renameMySqlMarriageColumn(
                    'person_user_id',
                    'member_id',
                    'BIGINT UNSIGNED NOT NULL',
                    'cascade'
                );
            } else {
                Schema::table('marriages', function (Blueprint $table) {
                    $table->renameColumn('person_user_id', 'member_id');
                });
            }
        }

        if (
            Schema::hasColumn('marriages', 'spouse_user_id')
            && ! Schema::hasColumn('marriages', 'spouse_id')
        ) {
            if (DB::getDriverName() === 'mysql') {
                $this->renameMySqlMarriageColumn(
                    'spouse_user_id',
                    'spouse_id',
                    'BIGINT UNSIGNED NULL',
                    'set null'
                );
            } else {
                Schema::table('marriages', function (Blueprint $table) {
                    $table->renameColumn('spouse_user_id', 'spouse_id');
                });
            }
        }

        if (DB::getDriverName() === 'mysql') {
            $this->ensureMySqlMarriageForeignKey('member_id', 'cascade');
            $this->ensureMySqlMarriageForeignKey('spouse_id', 'set null');
        }
    }

    private function renameMySqlMarriageColumn(
        string $from,
        string $to,
        string $definition,
        string $onDelete
    ): void {
        $foreignKey = $this->mySqlForeignKeyForColumn($from);

        if ($foreignKey) {
            DB::statement(sprintf(
                'ALTER TABLE `marriages` DROP FOREIGN KEY %s',
                $this->quoteMySqlIdentifier($foreignKey)
            ));
        }

        DB::statement(sprintf(
            'ALTER TABLE `marriages` CHANGE COLUMN %s %s %s',
            $this->quoteMySqlIdentifier($from),
            $this->quoteMySqlIdentifier($to),
            $definition
        ));

        Schema::table('marriages', function (Blueprint $table) use ($to, $onDelete) {
            $foreign = $table->foreign($to)
                ->references('user_id')
                ->on('users');

            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } else {
                $foreign->nullOnDelete();
            }
        });
    }

    private function ensureMySqlMarriageForeignKey(string $column, string $onDelete): void
    {
        if (
            ! Schema::hasColumn('marriages', $column)
            || $this->mySqlForeignKeyForColumn($column) !== null
        ) {
            return;
        }

        Schema::table('marriages', function (Blueprint $table) use ($column, $onDelete) {
            $foreign = $table->foreign($column)
                ->references('user_id')
                ->on('users');

            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } else {
                $foreign->nullOnDelete();
            }
        });
    }

    private function mySqlForeignKeyForColumn(string $column): ?string
    {
        return DB::table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'marriages')
            ->where('COLUMN_NAME', $column)
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');
    }

    private function quoteMySqlIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    private function addProvenanceColumns(): void
    {
        if (Schema::hasTable('users')) {
            $addSource = ! Schema::hasColumn('users', 'source');
            $addVerificationStatus = ! Schema::hasColumn('users', 'verification_status');

            if ($addSource || $addVerificationStatus) {
                Schema::table('users', function (Blueprint $table) use ($addSource, $addVerificationStatus) {
                    if ($addSource) {
                        $table->string('source')->nullable();
                    }

                    if ($addVerificationStatus) {
                        $table->string('verification_status')->default('unverified')->index();
                    }
                });
            }
        }

        if (Schema::hasTable('marriages')) {
            $addSource = ! Schema::hasColumn('marriages', 'source');
            $addVerificationStatus = ! Schema::hasColumn('marriages', 'verification_status');

            if ($addSource || $addVerificationStatus) {
                Schema::table('marriages', function (Blueprint $table) use ($addSource, $addVerificationStatus) {
                    if ($addSource) {
                        $table->string('source')->nullable();
                    }

                    if ($addVerificationStatus) {
                        $table->string('verification_status')->default('unverified')->index();
                    }
                });
            }
        }
    }

    private function createParentChildRelationsTable(): void
    {
        if (Schema::hasTable('parent_child_relations')) {
            return;
        }

        Schema::create('parent_child_relations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id');
            $table->unsignedBigInteger('child_id');
            $table->unsignedBigInteger('marriage_id')->nullable();
            $table->unsignedSmallInteger('child_order')->nullable();
            $table->string('source_page')->nullable();
            $table->string('verification_status')->default('unverified')->index();
            $table->timestamps();

            $table->unique('child_id');
            $table->unique(['marriage_id', 'child_order']);
            $table->index('parent_id');

            $table->foreign('parent_id')
                ->references('user_id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreign('child_id')
                ->references('user_id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreign('marriage_id')
                ->references('marriage_id')
                ->on('marriages')
                ->restrictOnDelete();
        });
    }

    private function backfillParentChildRelations(): void
    {
        if (
            ! Schema::hasTable('users')
            || ! Schema::hasTable('parent_child_relations')
            || ! Schema::hasColumn('users', 'parent_id')
        ) {
            return;
        }

        $hasParentMarriageId = Schema::hasColumn('users', 'parent_marriage_id');
        $hasChildOrder = Schema::hasColumn('users', 'child_order');
        $hasSourcePage = Schema::hasColumn('users', 'source_page');
        $hasVerificationStatus = Schema::hasColumn('users', 'verification_status');

        $columns = ['user_id', 'parent_id'];
        foreach ([
            'parent_marriage_id' => $hasParentMarriageId,
            'child_order' => $hasChildOrder,
            'source_page' => $hasSourcePage,
            'verification_status' => $hasVerificationStatus,
        ] as $column => $exists) {
            if ($exists) {
                $columns[] = $column;
            }
        }

        DB::table('users')
            ->select($columns)
            ->whereNotNull('parent_id')
            ->chunkById(500, function ($users) use (
                $hasParentMarriageId,
                $hasChildOrder,
                $hasSourcePage,
                $hasVerificationStatus
            ) {
                $childIds = $users->pluck('user_id');
                $existingChildIds = DB::table('parent_child_relations')
                    ->whereIn('child_id', $childIds)
                    ->pluck('child_id')
                    ->mapWithKeys(fn ($childId) => [(string) $childId => true]);
                $timestamp = now();
                $rows = [];

                foreach ($users as $user) {
                    if ($existingChildIds->has((string) $user->user_id)) {
                        continue;
                    }

                    $rows[] = [
                        'parent_id' => $user->parent_id,
                        'child_id' => $user->user_id,
                        'marriage_id' => $hasParentMarriageId ? $user->parent_marriage_id : null,
                        'child_order' => $hasChildOrder ? $user->child_order : null,
                        'source_page' => $hasSourcePage ? $user->source_page : null,
                        'verification_status' => $hasVerificationStatus
                            ? $user->verification_status
                            : 'unverified',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                if ($rows !== []) {
                    DB::table('parent_child_relations')->insert($rows);
                }
            }, 'user_id');
    }
};
