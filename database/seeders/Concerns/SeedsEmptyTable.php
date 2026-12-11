<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * For content lists that admins add to and delete from: seed them only on a
 * fresh install, so seeding again never overwrites, restores, or removes rows
 * an admin has managed. Child rows belong inside the closure so they are only
 * created together with the parents of the same run.
 *
 * The check reads the table itself rather than a model query, so a model scope
 * can never make a filled table look empty. The seed runs in a transaction so a
 * failure leaves the table empty and the next run seeds it in full.
 */
trait SeedsEmptyTable
{
    /**
     * @param  class-string<Model>  $model
     * @param  Closure(): void  $seed
     */
    protected function seedWhenEmpty(string $model, Closure $seed): void
    {
        $table = (new $model)->getTable();

        if (DB::table($table)->exists()) {
            return;
        }

        DB::transaction($seed);
    }
}
