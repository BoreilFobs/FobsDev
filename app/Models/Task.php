<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\Rule;

/** A piece of work, like a sprint ticket: description, status, priority, type, estimate, checklist. */
class Task extends Model
{
    /** status => [label, badge colour]; the order is the board's columns */
    public const STATUSES = [
        'a_faire' => ['À faire', 'secondary'],
        'en_cours' => ['En cours', 'primary'],
        'en_revue' => ['En revue', 'primary'],
        'bloque' => ['Bloquée', 'danger'],
        'fait' => ['Fait', 'success'],
    ];

    /** priority => [label, badge colour] */
    public const PRIORITIES = [
        'basse' => ['Basse', 'secondary'],
        'normale' => ['Normale', 'secondary'],
        'haute' => ['Haute', 'warning'],
        'urgente' => ['Urgente', 'danger'],
    ];

    /** type => [label, Bootstrap icon] */
    public const TYPES = [
        'tache' => ['Tâche', 'check2-square'],
        'fonctionnalite' => ['Fonctionnalité', 'stars'],
        'bug' => ['Bug', 'bug'],
        'amelioration' => ['Amélioration', 'arrow-up-circle'],
        'contenu' => ['Contenu', 'file-text'],
    ];

    protected $fillable = ['title', 'notes', 'status', 'priority', 'type', 'estimate', 'checklist', 'due_on', 'done_at', 'subject_type', 'subject_id', 'sprint_id', 'source'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime', 'checklist' => 'array', 'estimate' => 'decimal:2'];

    protected $attributes = ['status' => 'a_faire', 'priority' => 'normale', 'type' => 'tache'];

    protected static function booted(): void
    {
        // the status and done_at always agree, whichever one was changed
        static::saving(function (Task $task) {
            if ($task->isDirty('status') || ! $task->exists) {
                if ($task->status === 'fait') {
                    $task->done_at ??= now();
                } elseif ($task->isDirty('status')) {
                    $task->done_at = null;
                }
            }
            if ($task->isDirty('done_at') && ! $task->isDirty('status')) {
                $task->status = $task->done_at ? 'fait' : ($task->getOriginal('status') === 'fait' ? 'a_faire' : $task->status);
            }
            // a sprint belongs to one project: put in a sprint, the task moves to its project; moved to another project, it leaves the sprint
            if ($task->sprint_id && $task->isDirty(['sprint_id', 'subject_type', 'subject_id'])) {
                $projectId = Sprint::whereKey($task->sprint_id)->value('project_id');
                if ($task->isDirty('sprint_id')) {
                    [$task->subject_type, $task->subject_id] = ['project', $projectId];
                } elseif ($task->subject_type !== 'project' || (int) $task->subject_id !== (int) $projectId) {
                    $task->sprint_id = null;
                }
            }
        });
    }

    /** Validation shared by the admin and the assistant. On an update only the fields sent are checked. */
    public static function rules(bool $creating = true): array
    {
        return [
            'title' => ($creating ? '' : 'sometimes|').'required|string|max:255',
            'notes' => 'nullable|string|max:20000',
            'status' => ['sometimes', Rule::in(array_keys(self::STATUSES))],
            'priority' => ['sometimes', Rule::in(array_keys(self::PRIORITIES))],
            'type' => ['sometimes', Rule::in(array_keys(self::TYPES))],
            'estimate' => 'nullable|numeric|min:0|max:999',
            'due_on' => 'nullable|date',
            'sprint_id' => 'nullable|integer|exists:sprints,id',
            'checklist' => 'nullable|array|max:50',
            'checklist.*.text' => 'required|string|max:255',
            'checklist.*.done' => 'boolean',
        ];
    }

    /** The lead, quote or project the task is about, if any. */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('done_at');
    }

    /** Open tasks due on or before a day: today's list includes what is late. */
    public function scopeDueBy($query, $day)
    {
        return $query->open()->whereNotNull('due_on')->whereDate('due_on', '<=', $day);
    }

    public function getIsOverdueAttribute(): bool
    {
        return ! $this->done_at && $this->due_on?->lt(today());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? 'secondary';
    }

    public function getPriorityLabelAttribute(): string
    {
        return self::PRIORITIES[$this->priority][0] ?? $this->priority;
    }

    public function getPriorityColorAttribute(): string
    {
        return self::PRIORITIES[$this->priority][1] ?? 'secondary';
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }

    public function getTypeIconAttribute(): string
    {
        return self::TYPES[$this->type][1] ?? 'check2-square';
    }

    /** "2/5" for a checklist, null without one. */
    public function getChecklistProgressAttribute(): ?string
    {
        $items = $this->checklist ?? [];

        return $items ? collect($items)->where('done', true)->count().'/'.count($items) : null;
    }

    /** Hours, French style: 1,5 h. */
    public function getEstimateLabelAttribute(): ?string
    {
        return $this->estimate === null ? null : rtrim(rtrim(number_format((float) $this->estimate, 2, ',', ''), '0'), ',').' h';
    }
}
