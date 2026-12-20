<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A stretch of work on a project (usually one or two weeks) with a goal. Tasks outside any sprint are the backlog. */
class Sprint extends Model
{
    protected $fillable = ['project_id', 'name', 'goal', 'starts_on', 'ends_on', 'closed_at'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];

    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'goal' => 'nullable|string|max:2000',
            'starts_on' => 'required|date',
            'ends_on' => 'required|date|after_or_equal:starts_on',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** a_venir, en_cours or termine; a sprint past its end stays "en cours" until it is closed. */
    public function getStateAttribute(): string
    {
        return match (true) {
            (bool) $this->closed_at => 'termine',
            $this->starts_on->isFuture() => 'a_venir',
            default => 'en_cours',
        };
    }

    public function getStateLabelAttribute(): string
    {
        return ['a_venir' => 'À venir', 'en_cours' => 'En cours', 'termine' => 'Terminé'][$this->state];
    }

    /** Ends the sprint: what is not done goes to another sprint of the same project, or back to the backlog. */
    public function close(?Sprint $next = null): int
    {
        $moved = $this->tasks()->open()->update(['sprint_id' => $next?->id]);
        $this->update(['closed_at' => now()]);

        return $moved;
    }

    /** "Sprint 3" for the next one of a project. */
    public static function nextName(Project $project): string
    {
        return 'Sprint '.($project->sprints()->count() + 1);
    }
}
