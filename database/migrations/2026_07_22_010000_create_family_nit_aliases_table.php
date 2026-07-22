<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('family_nit_aliases')) {
            return;
        }

        Schema::create('family_nit_aliases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('nit')->unique();
            $table->string('source_page')->nullable();
            $table->text('source_notes')->nullable();
            $table->string('source');
            $table->string('verification_status')->default('needs_review')->index();
            $table->timestamps();

            $table->index('user_id');
            $table->foreign('user_id')
                ->references('user_id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Alias NIT becomes canonical source data once curated. A normal
        // rollback must not silently discard credentials or source paths.
    }
};
