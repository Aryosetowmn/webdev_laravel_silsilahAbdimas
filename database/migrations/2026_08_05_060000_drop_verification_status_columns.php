<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'verification_status')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['verification_status']);
                $table->dropColumn('verification_status');
            });
        }

        if (Schema::hasColumn('marriages', 'verification_status')) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->dropIndex(['verification_status']);
                $table->dropColumn('verification_status');
            });
        }

        if (Schema::hasColumn('parent_child_relations', 'verification_status')) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->dropIndex(['verification_status']);
                $table->dropColumn('verification_status');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'verification_status')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('verification_status')->default('unverified')->index();
            });
        }

        if (! Schema::hasColumn('marriages', 'verification_status')) {
            Schema::table('marriages', function (Blueprint $table) {
                $table->string('verification_status')->default('unverified')->index();
            });
        }

        if (! Schema::hasColumn('parent_child_relations', 'verification_status')) {
            Schema::table('parent_child_relations', function (Blueprint $table) {
                $table->string('verification_status')->default('unverified')->index();
            });
        }
    }
};
