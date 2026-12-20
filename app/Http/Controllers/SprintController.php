<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sprints of a project: start one, change it, close it (unfinished tasks move on), delete it (its tasks go back to the backlog). */
class SprintController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $sprint = $project->sprints()->create($request->validate(Sprint::rules()));

        return redirect(TaskController::groupUrl($project).'?sprint='.$sprint->id)->with('success', "{$sprint->name} créé.");
    }

    public function update(Request $request, Sprint $sprint)
    {
        $sprint->update($request->validate(Sprint::rules()));

        return back()->with('success', 'Sprint modifié.');
    }

    public function close(Request $request, Sprint $sprint)
    {
        $to = $request->validate(['move_to' => ['nullable', Rule::exists('sprints', 'id')->where('project_id', $sprint->project_id)->whereNull('closed_at')]])['move_to'] ?? null;
        $next = $to && (int) $to !== $sprint->id ? Sprint::find($to) : null;
        $moved = $sprint->close($next);

        return redirect(TaskController::groupUrl($sprint->project).'?sprint='.($next?->id ?? 'backlog'))
            ->with('success', "{$sprint->name} clos. ".($moved ? "$moved ".($moved > 1 ? 'tâches non terminées passent' : 'tâche non terminée passe').' dans '.($next?->name ?? 'le backlog').'.' : 'Tout était fait.'));
    }

    public function destroy(Sprint $sprint)
    {
        $project = $sprint->project;
        $sprint->delete();

        return redirect(TaskController::groupUrl($project).'?sprint=backlog')->with('success', 'Sprint supprimé. Ses tâches sont dans le backlog.');
    }
}
