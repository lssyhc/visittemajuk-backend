<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Intentionally empty: reviews are append-only, so (destination_id, name)
     * must not be unique. Adding the index here also failed with error 1062 on
     * databases that already held duplicate reviews. Databases that ran the old
     * version of this migration lose the index in
     * 2026_12_10_000000_drop_unique_constraint_from_reviews_table.
     */
    public function up(): void
    {
        //
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasIndex('reviews', ['destination_id', 'name'], 'unique')) {
            return;
        }

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['destination_id', 'name']);
        });
    }
};
