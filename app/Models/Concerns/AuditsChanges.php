<?php

namespace App\Models\Concerns;

use App\Services\Audit;

trait AuditsChanges
{
    public static function bootAuditsChanges(): void
    {
        static::created(fn ($model) => app(Audit::class)->modelChanged($model, 'created'));
        static::updated(fn ($model) => app(Audit::class)->modelChanged($model, 'updated'));
        static::deleted(fn ($model) => app(Audit::class)->modelChanged($model, 'deleted'));
    }

    // Keep the write and its audit entry atomic, including writes outside a larger workflow.
    public function save(array $options = [])
    {
        return $this->getConnection()->transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return $this->getConnection()->transaction(fn () => parent::delete());
    }
}
