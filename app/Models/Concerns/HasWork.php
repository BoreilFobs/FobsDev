<?php

namespace App\Models\Concerns;

use App\Models\Activity;
use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Tasks and journal entries hang off a lead, a quote or a project, and go with it when it is deleted. */
trait HasWork
{
    public static function bootHasWork(): void
    {
        static::deleting(function ($model) {
            $model->tasks()->delete();
            $model->activities()->reorder()->delete();
        });
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest('happened_at');
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject');
    }
}
