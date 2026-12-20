<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class TaskController extends Controller
{
    /** How a group shows in the address: /dashboard/taches/projet-4, prospect-12, devis-3, sans-projet. */
    private const SLUGS = ['project' => 'projet', 'lead' => 'prospect', 'quote' => 'devis'];

    /** The list of projects, like Notion's list of pages; or every open task by date (late, today, soon, someday). */
    public function index(Request $request)
    {
        $view = $request->query('vue') === 'date' ? 'date' : 'projets';
        $open = Task::open()->with('subject')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get();
        $data = ['view' => $view, 'openCount' => $open->count(), 'subjects' => self::subjects()];

        if ($view === 'date') {
            $data['groups'] = self::byDate($open);
            $data['done'] = Task::whereNotNull('done_at')->with('subject')->latest('done_at')->take(15)->get();
        } else {
            $data['projects'] = self::byProject($open);
        }

        return view('dashboard.tasks.index', $data);
    }

    /**
     * The tasks of one project (or lead, quote, or of nothing), opened from the list. A project's tasks can be
     * narrowed to one sprint or the backlog, and shown as a board by status (default for projects) or a list by date.
     */
    public function group(Request $request, string $groupe)
    {
        $subject = null;
        if ($groupe !== 'sans-projet') {
            [$slug, $id] = explode('-', $groupe, 2);
            $subject = Relation::getMorphedModel(array_search($slug, self::SLUGS, true))::findOrFail($id);
        }
        $project = $subject instanceof Project ? $subject : null;
        $sprints = $project ? $project->sprints()->withCount(['tasks', 'tasks as open_count' => fn ($q) => $q->open()])->get() : collect();

        // which tasks: ?sprint=ID, backlog or tous; a project opens on its current sprint
        $pick = (string) $request->query('sprint', $project?->currentSprint()?->id ?? 'tous');
        $sprint = ctype_digit($pick) ? $sprints->firstWhere('id', (int) $pick) : null;
        abort_if(ctype_digit($pick) && ! $sprint, 404);
        $about = fn ($q) => $subject ? $q->whereMorphedTo('subject', $subject) : $q->whereNull('subject_type');
        $scope = fn ($q) => $about($q)->when($sprint, fn ($q) => $q->where('sprint_id', $sprint->id))->when($pick === 'backlog', fn ($q) => $q->whereNull('sprint_id'));

        $open = Task::open()->where($scope)->with('subject', 'sprint')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get();
        $done = Task::whereNotNull('done_at')->where($scope)->with('subject', 'sprint')->latest('done_at')->take(50)->get();
        $doneCount = Task::whereNotNull('done_at')->where($about)->count();
        $openCount = Task::open()->where($about)->count();

        return view('dashboard.tasks.group', [
            'g' => self::describe($subject) + ['openCount' => $openCount, 'doneCount' => $doneCount, 'total' => $openCount + $doneCount],
            'project' => $project,
            'sprints' => $sprints,
            'sprint' => $sprint,
            'pick' => $sprint ? (string) $sprint->id : ($pick === 'backlog' ? 'backlog' : 'tous'),
            'backlogCount' => $project ? Task::open()->where($about)->whereNull('sprint_id')->count() : 0,
            'view' => $request->query('vue', $project ? 'tableau' : 'liste') === 'liste' ? 'liste' : 'tableau',
            'open' => $open,
            'done' => $done,
            'groups' => self::byDate($open),
            'sprintDone' => $sprint ? $sprint->tasks()->whereNotNull('done_at')->count() : 0,
            'sprintHours' => $sprint ? [(float) $sprint->tasks()->whereNotNull('done_at')->sum('estimate'), (float) $sprint->tasks()->sum('estimate')] : null,
        ]);
    }

    /** A full form for a task: description, status, priority, type, estimate, sprint, checklist. */
    public function create(Request $request)
    {
        $task = new Task(['due_on' => null]);
        if (preg_match('/^(lead|quote|project):\d+$/', (string) $request->query('sujet'))) {
            [$task->subject_type, $task->subject_id] = explode(':', $request->query('sujet'));
        }
        if ($sprint = Sprint::whereNull('closed_at')->find($request->query('sprint'))) {
            [$task->sprint_id, $task->subject_type, $task->subject_id] = [$sprint->id, 'project', $sprint->project_id];
        }

        return view('dashboard.tasks.create', ['task' => $task, 'subjects' => self::subjects(), 'sprints' => self::openSprints()]);
    }

    public function show(Task $task)
    {
        $task->load('subject', 'sprint');

        return view('dashboard.tasks.show', ['task' => $task, 'subjects' => self::subjects(), 'sprints' => self::openSprints($task->sprint)]);
    }

    public static function byDate(Collection $open): array
    {
        return [
            'late' => $open->filter(fn ($t) => $t->due_on?->lt(today())),
            'today' => $open->filter(fn ($t) => $t->due_on?->isToday()),
            'soon' => $open->filter(fn ($t) => $t->due_on?->gt(today())),
            'someday' => $open->whereNull('due_on'),
        ];
    }

    /** Address of the task list of a project, lead or quote; null for the tasks about nothing. */
    public static function groupUrl(?Model $subject): string
    {
        return route('dashboard.tasks.group', $subject ? self::SLUGS[$subject->getMorphClass()].'-'.$subject->getKey() : 'sans-projet');
    }

    /**
     * One group per project (projects in progress always show, so a task can be added to them),
     * then per lead and quote that has open tasks, then the tasks about nothing. Counts only: the tasks open on their own page.
     */
    public static function byProject(Collection $open): Collection
    {
        $doneCounts = Task::whereNotNull('done_at')->selectRaw('subject_type, subject_id, count(*) as n')->groupBy('subject_type', 'subject_id')->get()
            ->mapWithKeys(fn ($r) => [($r->subject_type ? "{$r->subject_type}:{$r->subject_id}" : 'none') => (int) $r->n]);
        $key = fn (?Model $s) => $s ? $s->getMorphClass().':'.$s->getKey() : 'none';

        $subjects = Project::where('status', 'en_cours')->get()->mapWithKeys(fn ($p) => [$key($p) => $p])
            ->union($open->mapWithKeys(fn ($t) => [$key($t->subject) => $t->subject]))
            ->put('none', null);

        return $subjects->map(function (?Model $s, string $k) use ($open, $doneCounts, $key) {
            $openHere = $open->filter(fn ($t) => $key($t->subject) === $k)->values();
            $doneHere = $doneCounts[$k] ?? 0;

            return self::describe($s) + [
                'open' => $openHere,
                'late' => $openHere->filter(fn ($t) => $t->is_overdue)->count(),
                'next' => $openHere->first()?->due_on,
                'doneCount' => $doneHere,
                'total' => $openHere->count() + $doneHere,
            ];
        })->sortBy('sort')->values();
    }

    /** Name, kind, icon and links of a group; $s is a project, lead or quote, or null for tasks about nothing. */
    private static function describe(?Model $s): array
    {
        [$rank, $kind, $icon] = match (true) {
            $s instanceof Project => [$s->status === 'en_cours' ? 0 : 1, $s->client_name ? 'Projet client' : 'Projet interne', 'briefcase'],
            $s instanceof Lead => [2, 'Prospect', 'crosshair'],
            $s instanceof Quote => [3, 'Devis', 'file-earmark-text'],
            default => [4, null, 'inbox'],
        };
        $title = $s ? ($s->title ?? $s->company_name ?? $s->full_name) : 'Sans projet';

        return [
            'key' => $s ? $s->getMorphClass().':'.$s->getKey() : '',
            'subject' => $s,
            'title' => $title,
            'kind' => $kind,
            'icon' => $icon,
            'tasksUrl' => self::groupUrl($s),
            'url' => match (true) {
                $s instanceof Project => route('dashboard.projects.show', $s),
                $s instanceof Lead => route('dashboard.leads.show', $s),
                $s instanceof Quote => route('dashboard.quotes.show', $s),
                default => null,
            },
            'due' => $s instanceof Project && $s->status === 'en_cours' ? $s->due_on : null,
            'sort' => sprintf('%d-%s-%s', $rank, $s instanceof Project ? ($s->due_on?->format('Ymd') ?? '99999999') : '', mb_strtolower($title)),
        ];
    }

    public function store(Request $request)
    {
        $data = $this->fields($request, true);
        if ($items = self::lines($request->input('new_items'))) {
            $data['checklist'] = array_map(fn ($t) => ['text' => $t, 'done' => false], $items);
        }
        $task = Task::create($data);

        // the full form goes on to the project's tasks; the quick add stays where it was
        return ($request->boolean('detailed') ? redirect(self::groupUrl($task->subject)) : back())->with('success', 'Tâche ajoutée.');
    }

    /** Any subset of the fields: the full form, the quick edit, or a move on the board. */
    public function update(Request $request, Task $task)
    {
        $task->update($this->fields($request, false));

        return back()->with('success', $request->has('title') ? 'Tâche modifiée.' : "« {$task->title} » : {$task->status_label}.");
    }

    /** Ticks items, renames or removes them (an emptied text removes the item), adds new ones (one per line). */
    public function checklist(Request $request, Task $task)
    {
        $data = $request->validate(['items' => 'nullable|array|max:50', 'items.*.text' => 'nullable|string|max:255', 'items.*.done' => 'nullable|boolean', 'new_items' => 'nullable|string|max:5000']);
        $items = collect($data['items'] ?? [])->filter(fn ($i) => trim((string) ($i['text'] ?? '')) !== '')
            ->map(fn ($i) => ['text' => trim($i['text']), 'done' => (bool) ($i['done'] ?? false)])->values();
        foreach (self::lines($data['new_items'] ?? null) as $text) {
            $items->push(['text' => $text, 'done' => false]);
        }
        $task->update(['checklist' => $items->take(50)->all() ?: null]);

        return back()->with('success', 'Sous-tâches enregistrées.');
    }

    /** Ticks or unticks a task. */
    public function toggle(Task $task)
    {
        $task->update(['status' => $task->done_at ? 'a_faire' : 'fait']);

        return back()->with('success', $task->done_at ? 'Tâche terminée.' : 'Tâche rouverte.');
    }

    public function destroy(Request $request, Task $task)
    {
        $back = self::groupUrl($task->subject);
        $task->delete();

        // deleting from the task's own page goes back to its project
        return (str_ends_with((string) parse_url(url()->previous(), PHP_URL_PATH), '/taches/'.$task->id) ? redirect($back) : back())->with('success', 'Tâche supprimée.');
    }

    private function fields(Request $request, bool $creating): array
    {
        $data = $request->validate(Task::rules($creating) + ['subject' => ['nullable', 'regex:/^(lead|quote|project):\d+$/']]);
        if ($request->has('subject')) { // a form without the field keeps what the task is about
            [$data['subject_type'], $data['subject_id']] = ($data['subject'] ?? null) ? explode(':', $data['subject']) : [null, null];
        }
        unset($data['subject'], $data['checklist']); // the checklist has its own form

        return $data;
    }

    /** Non-empty trimmed lines of a textarea, at most 50. */
    private static function lines(?string $text): array
    {
        return array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text)))), 0, 50);
    }

    /** Sprints a task can go in, grouped by project for the select; a closed one stays listed if the task is in it. */
    private static function openSprints(?Sprint $keep = null): array
    {
        return Sprint::with('project')->whereNull('closed_at')->orWhere('id', $keep?->id)->orderBy('starts_on')->get()
            ->groupBy(fn ($s) => $s->project->title)
            ->map(fn ($g) => $g->mapWithKeys(fn ($s) => [$s->id => $s->name.($s->closed_at ? ' (terminé)' : '')])->all())->all();
    }

    /** What a task can be about, for the select: open leads, open projects, quotes still being handled. */
    public static function subjects(): array
    {
        return [
            'Projets' => Project::where('status', 'en_cours')->orderBy('title')->pluck('title', 'id')->mapWithKeys(fn ($n, $id) => ["project:$id" => $n])->all(),
            'Prospects' => Lead::whereNotIn('status', [Lead::STATUS_WEBSITE_DELIVERED])->orderBy('company_name')->pluck('company_name', 'id')->mapWithKeys(fn ($n, $id) => ["lead:$id" => $n])->all(),
            'Devis' => Quote::whereIn('status', ['nouveau', 'en_cours'])->latest()->pluck('full_name', 'id')->mapWithKeys(fn ($n, $id) => ["quote:$id" => $n])->all(),
        ];
    }
}
