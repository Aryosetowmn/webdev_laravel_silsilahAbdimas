<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SPOUSE_UNIQUE_INDEX = 'marriages_spouse_id_unique';

    private const SPOUSE_INDEX = 'marriages_spouse_id_index';

    private const MEMBER_ROLE_INDEX = 'marriages_member_id_member_role_index';

    private const SPOUSE_ROLE_INDEX = 'marriages_spouse_id_spouse_role_index';

    public function up(): void
    {
        $this->addGenderColumn();
        $this->addMarriageRoleColumns();
        $this->addRoleIndexes();
        $this->replaceSpouseUniqueIndex();
    }

    public function down(): void
    {
        // Gender and marriage roles become curated source data. Restoring the
        // old spouse_id uniqueness could reject valid husband participation,
        // so rollback intentionally preserves both data and indexes.
    }

    private function addGenderColumn(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'gender')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('gender', 16)->nullable();
        });
    }

    private function addMarriageRoleColumns(): void
    {
        if (! Schema::hasTable('marriages')) {
            return;
        }

        $addMemberRole = ! Schema::hasColumn('marriages', 'member_role');
        $addSpouseRole = ! Schema::hasColumn('marriages', 'spouse_role');
        if (! $addMemberRole && ! $addSpouseRole) {
            return;
        }

        Schema::table('marriages', function (Blueprint $table) use ($addMemberRole, $addSpouseRole) {
            if ($addMemberRole) {
                $table->string('member_role', 16)->nullable();
            }
            if ($addSpouseRole) {
                $table->string('spouse_role', 16)->nullable();
            }
        });
    }

    private function addRoleIndexes(): void
    {
        if (! Schema::hasTable('marriages')) {
            return;
        }

        if (! $this->indexExists('marriages', self::MEMBER_ROLE_INDEX)) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->index(['member_id', 'member_role'], self::MEMBER_ROLE_INDEX);
            });
        }
        if (! $this->indexExists('marriages', self::SPOUSE_ROLE_INDEX)) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->index(['spouse_id', 'spouse_role'], self::SPOUSE_ROLE_INDEX);
            });
        }
    }

    private function replaceSpouseUniqueIndex(): void
    {
        if (! Schema::hasTable('marriages') || ! Schema::hasColumn('marriages', 'spouse_id')) {
            return;
        }

        // Add the replacement first so MySQL can keep using it for the spouse
        // foreign key while the old unique index is removed.
        if (! $this->indexExists('marriages', self::SPOUSE_INDEX)) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->index('spouse_id', self::SPOUSE_INDEX);
            });
        }

        if ($this->indexExists('marriages', self::SPOUSE_UNIQUE_INDEX)) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->dropUnique(self::SPOUSE_UNIQUE_INDEX);
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        if (DB::getDriverName() === 'mysql') {
            return DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $table)
                ->where('INDEX_NAME', $index)
                ->exists();
        }

        if (DB::getDriverName() === 'sqlite') {
            $quotedTable = str_replace("'", "''", $table);

            return collect(DB::select("PRAGMA index_list('{$quotedTable}')"))
                ->contains(fn ($candidate) => (string) $candidate->name === $index);
        }

        throw new RuntimeException(
            'Unsupported database driver for marriage role indexes: '.DB::getDriverName()
        );
    }
};
