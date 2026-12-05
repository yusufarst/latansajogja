<?php

namespace App\Models\Concerns;

/**
 * Optimistic concurrency (docs/03-DATABASE.md §1): every update raises `version` and records `updated_by`.
 * Callers compare the version the user saw with `assertVersion()` before saving.
 */
trait HasVersion
{
    public static function bootHasVersion(): void
    {
        static::updating(function ($model): void {
            $model->version = (int) $model->getOriginal('version') + 1;
            if (auth()->id() !== null) {
                $model->updated_by = auth()->id();
            }
        });
    }
}
