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
     * Removes the (destination_id, name) unique index left behind by the old
     * version of 2026_07_31_033301, because reviews are append-only. Databases
     * that never received the index are left untouched.
     */
    public function up(): void
    {
        if (! Schema::hasIndex('reviews', ['destination_id', 'name'], 'unique')) {
            return;
        }

        $needsForeignKeyIndex = ! Schema::hasIndex('reviews', ['destination_id']);

        Schema::table('reviews', function (Blueprint $table) use ($needsForeignKeyIndex) {
            // MySQL dropped the implicit index of reviews_destination_id_foreign
            // when the unique index took over the constraint, and refuses to drop
            // an index a foreign key still needs. Restore it first, under the
            // name a fresh migration gives it.
            if ($needsForeignKeyIndex) {
                $table->index('destination_id', 'reviews_destination_id_foreign');
            }

            $table->dropUnique(['destination_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Intentionally empty: the unique index is retired, and restoring it would
     * fail once duplicate reviews exist.
     */
    public function down(): void
    {
        //
    }
};
