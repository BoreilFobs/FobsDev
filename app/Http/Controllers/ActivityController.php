<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The journal: what was said to whom and when, plus the next follow-up. */
class ActivityController extends Controller
{
    public function store(Request $request, string $type, int $id)
    {
        $subject = $this->subject($type, $id);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Activity::TYPES))],
            'body' => 'nullable|string|max:5000',
            'happened_on' => 'required|date|before_or_equal:today',
            'follow_up_on' => 'nullable|date|after_or_equal:today',
        ]);

        $followUp = $data['follow_up_on'] ?? null;
        Activity::record($subject, $data['type'], $data['body'] ?? null, $data['happened_on'], $followUp);

        return back()->with('success', $followUp ? 'Échange noté, relance prévue le '.date('d/m/Y', strtotime($followUp)).'.' : 'Échange noté.');
    }

    public function destroy(Activity $activity)
    {
        $activity->delete();

        return back()->with('success', 'Entrée du journal supprimée.');
    }

    private function subject(string $type, int $id): Lead|Quote|Project
    {
        $class = Relation::getMorphedModel($type);
        abort_unless(in_array($class, [Lead::class, Quote::class, Project::class], true), 404);

        return $class::findOrFail($id);
    }
}
