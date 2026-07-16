<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marriages')) {
            Schema::create('marriages', function (Blueprint $table) {
                $table->id('marriage_id');
                $table->unsignedBigInteger('member_id');
                $table->unsignedBigInteger('spouse_id')->nullable();
                $table->unsignedSmallInteger('marriage_order');
                $table->string('source_page')->nullable();
                $table->timestamps();

                $table->unique(['member_id', 'marriage_order']);
                $table->unique('spouse_id');
                $table->foreign('member_id')
                    ->references('user_id')
                    ->on('users')
                    ->cascadeOnDelete();
                $table->foreign('spouse_id')
                    ->references('user_id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('users')) {
            return;
        }

        $addLegacyFamilyTreeId = ! Schema::hasColumn('users', 'legacy_family_tree_id');
        $addParentMarriageId = ! Schema::hasColumn('users', 'parent_marriage_id');
        $addChildOrder = ! Schema::hasColumn('users', 'child_order');
        $addLevel = ! Schema::hasColumn('users', 'level');
        $addIsFamilyMember = ! Schema::hasColumn('users', 'is_family_member');
        $addSourcePage = ! Schema::hasColumn('users', 'source_page');
        $addSourceNotes = ! Schema::hasColumn('users', 'source_notes');

        if (
            $addLegacyFamilyTreeId
            || $addParentMarriageId
            || $addChildOrder
            || $addLevel
            || $addIsFamilyMember
            || $addSourcePage
            || $addSourceNotes
        ) {
            Schema::table('users', function (Blueprint $table) use (
                $addLegacyFamilyTreeId,
                $addParentMarriageId,
                $addChildOrder,
                $addLevel,
                $addIsFamilyMember,
                $addSourcePage,
                $addSourceNotes
            ) {
                if ($addLegacyFamilyTreeId) {
                    $table->string('legacy_family_tree_id')->nullable()->unique();
                }

                if ($addParentMarriageId) {
                    $table->unsignedBigInteger('parent_marriage_id')->nullable()->index();
                }

                if ($addChildOrder) {
                    $table->unsignedSmallInteger('child_order')->nullable();
                }

                if ($addLevel) {
                    $table->unsignedSmallInteger('level')->nullable();
                }

                if ($addIsFamilyMember) {
                    $table->boolean('is_family_member')->default(true)->index();
                }

                if ($addSourcePage) {
                    $table->string('source_page')->nullable();
                }

                if ($addSourceNotes) {
                    $table->text('source_notes')->nullable();
                }
            });
        }

        if ($addChildOrder && Schema::hasColumn('users', 'parent_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->index(['parent_id', 'child_order']);
            });
        }

        if (
            $addLegacyFamilyTreeId
            && Schema::hasColumn('users', 'family_tree_id')
            && ! $this->hasDuplicateFamilyTreeIds()
        ) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('family_tree_id');
            });
        }

        // SQLite cannot reliably add a named foreign key to an existing table.
        if ($addParentMarriageId && DB::getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->foreign('parent_marriage_id')
                    ->references('marriage_id')
                    ->on('marriages')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // This migration also adopts normalized tables/columns that may have
        // been imported before Laravel recorded the migration. A rollback
        // cannot distinguish adopted schema from schema created here, so it
        // intentionally never drops family data.
    }

    private function hasDuplicateFamilyTreeIds(): bool
    {
        return DB::table('users')
            ->whereNotNull('family_tree_id')
            ->select('family_tree_id')
            ->groupBy('family_tree_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
    }
};
