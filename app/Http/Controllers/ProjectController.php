<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quote;
use Illuminate\Http\Request;

/** Signed work: price, payments and receipts, delivery. */
class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('statut', 'en_cours');
        $projects = Project::withSum('payments', 'amount')
            ->when($status !== 'tous', fn ($q) => $q->where('status', $status))
            ->orderByRaw('due_on is null')->orderBy('due_on')->latest('id')
            ->get();
        $live = Project::where('status', '!=', 'annule')->withSum('payments', 'amount')->get();
        $totals = ['amount' => $live->sum('amount'), 'paid' => $live->sum('paid'), 'balance' => $live->sum('balance')];

        return view('dashboard.projects.index', compact('projects', 'status', 'totals'));
    }

    /** A new project, filled in from the lead or the quote it comes from. */
    public function create(Request $request)
    {
        $project = Project::draft(Lead::find($request->query('lead')), Quote::find($request->query('quote')));

        return view('dashboard.projects.form', compact('project'));
    }

    public function store(Request $request)
    {
        $project = Project::create($this->fields($request));
        $project->advanceOrigin();

        return redirect()->route('dashboard.projects.show', $project)->with('success', 'Projet créé.');
    }

    public function show(Project $project)
    {
        $project->load(['payments', 'activities', 'lead', 'quote'])->loadSum('payments', 'amount');
        $tasks = $project->tasks()->orderByRaw('done_at is not null')->orderBy('due_on')->get();
        $expenses = $project->expenses()->latest('spent_on')->get();

        return view('dashboard.projects.show', compact('project', 'tasks', 'expenses'));
    }

    public function edit(Project $project)
    {
        return view('dashboard.projects.form', compact('project'));
    }

    public function update(Request $request, Project $project)
    {
        $project->update($this->fields($request));
        $project->advanceOrigin();

        return redirect()->route('dashboard.projects.show', $project)->with('success', 'Projet enregistré.');
    }

    public function destroy(Project $project)
    {
        $project->delete();

        return redirect()->route('dashboard.projects.index')->with('success', 'Projet supprimé, avec ses paiements.');
    }

    public function storePayment(Request $request, Project $project)
    {
        $data = $request->validate(Payment::rules());
        $payment = $project->payments()->create($data);

        return back()->with('success', "Paiement enregistré, reçu {$payment->number}.");
    }

    public function destroyPayment(Payment $payment)
    {
        $payment->delete();

        return back()->with('success', "Paiement {$payment->number} supprimé.");
    }

    /** A receipt to print or save as PDF from the browser. */
    public function receipt(Payment $payment)
    {
        $payment->load('project');
        $paidSoFar = $payment->project->payments()->where(fn ($q) => $q->where('paid_on', '<', $payment->paid_on)->orWhere(fn ($q) => $q->where('paid_on', $payment->paid_on)->where('id', '<=', $payment->id)))->sum('amount');

        return view('dashboard.projects.receipt', ['payment' => $payment, 'project' => $payment->project, 'paidSoFar' => (float) $paidSoFar]);
    }

    private function fields(Request $request): array
    {
        $data = $request->validate(Project::rules());
        $data['amount'] ??= 0;

        return $data;
    }
}
