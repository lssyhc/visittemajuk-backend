<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * For settings stored as one row per key: create the keys that are missing
 * with their default values and leave every existing row as the admin left it.
 */
trait SeedsMissingKeys
{
    /**
     * @param  class-string<Model>  $model
     * @param  iterable<array<string, mixed>>  $rows
     */
    protected function createMissingKeys(string $model, string $keyColumn, iterable $rows): void
    {
        foreach ($rows as $row) {
            $model::query()->firstOrCreate([$keyColumn => $row[$keyColumn]], $row);
        }
    }
}
