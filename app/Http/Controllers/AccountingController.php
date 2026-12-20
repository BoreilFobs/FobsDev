<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use App\Models\RecurringExpense;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The books: money in (payments), money out (expenses, recurring ones written automatically). */
class AccountingController extends Controller
{
    public const CURRENCIES = ['FCFA', '€', '$'];

    public function index(Request $request)
    {
        RecurringExpense::catchUp();

        $month = rescue(fn () => Carbon::createFromFormat('!Y-m', (string) $request->query('mois')), today()->startOfMonth(), false);
        [$from, $to] = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];

        $payments = Payment::with('project')->whereBetween('paid_on', [$from, $to])->get();
        $expenses = Expense::with('project')->whereBetween('spent_on', [$from, $to])->get();
        // a daily cost would bury the month under identical lines: its entries fold into one line
        $auto = $expenses->whereNotNull('recurring_expense_id')->groupBy('recurring_expense_id')->filter(fn ($g) => $g->count() > 1);
        $entries = $payments->map(fn ($p) => ['kind' => 'in', 'date' => $p->paid_on, 'model' => $p])
            ->concat($expenses->reject(fn ($e) => $auto->has($e->recurring_expense_id))->map(fn ($e) => ['kind' => 'out', 'date' => $e->spent_on, 'model' => $e]))
            ->concat($auto->map(fn ($g) => ['kind' => 'auto', 'date' => $g->max('spent_on'), 'model' => $g->sortByDesc('spent_on')->first(), 'items' => $g->sortByDesc('spent_on')->values()])->values())
            ->sortByDesc(fn ($e) => $e['date']->format('Ymd').str_pad($e['model']->id, 9, '0', STR_PAD_LEFT))->values();

        // the twelve months of the year, for the chart and its table
        $january = $month->copy()->startOfYear();
        $year = ['in' => monthly_totals(Payment::query(), 'paid_on', $january, 12, 'amount'), 'out' => monthly_totals(Expense::query(), 'spent_on', $january, 12, 'amount')];
        $before = $month->copy()->subMonth();
        $last = [
            'label' => ucfirst($before->locale('fr')->isoFormat('MMMM')),
            'in' => (float) Payment::whereBetween('paid_on', [$before->copy()->startOfMonth(), $before->copy()->endOfMonth()])->sum('amount'),
            'out' => (float) Expense::whereBetween('spent_on', [$before->copy()->startOfMonth(), $before->copy()->endOfMonth()])->sum('amount'),
        ];

        return view('dashboard.accounting.index', [
            'month' => $month,
            'income' => (float) $payments->sum('amount'),
            'spent' => (float) $expenses->sum('amount'),
            'byCategory' => $expenses->groupBy('category')->map->sum('amount')->sortDesc(),
            'entries' => $entries,
            'year' => $year,
            'last' => $last,
            'toReceive' => Project::where('status', '!=', 'annule')->withSum('payments', 'amount')->get()->sum('balance'),
            'recurring' => RecurringExpense::orderByDesc('active')->orderBy('label')->get(),
            'projects' => Project::orderByDesc('id')->pluck('title', 'id'),
            'currency' => Setting::get('currency', 'FCFA'),
        ]);
    }

    /** The "Ajouter une dépense" window: a one-off expense, or a recurring one when kind is recurrente. */
    public function storeExpense(Request $request)
    {
        if ($request->input('kind') === 'recurrente') {
            return $this->storeRecurring($request);
        }
        Expense::create($this->expense($request));

        return back()->with('success', 'Dépense enregistrée.');
    }

    public function updateExpense(Request $request, Expense $expense)
    {
        $expense->update($this->expense($request));

        return back()->with('success', 'Dépense modifiée.');
    }

    public function destroyExpense(Expense $expense)
    {
        $expense->delete();

        return back()->with('success', 'Dépense supprimée.');
    }

    public function storeRecurring(Request $request)
    {
        RecurringExpense::start($request->validate(RecurringExpense::rules()));

        return back()->with('success', 'Dépense récurrente ajoutée. Les jours déjà passés sont comptés.');
    }

    public function toggleRecurring(RecurringExpense $recurring)
    {
        $recurring->setActive(! $recurring->active);

        return back()->with('success', $recurring->active ? 'Dépense récurrente reprise.' : 'Dépense récurrente en pause.');
    }

    public function destroyRecurring(RecurringExpense $recurring)
    {
        $recurring->delete();

        return back()->with('success', 'Dépense récurrente arrêtée. Les dépenses déjà comptées restent.');
    }

    public function currency(Request $request)
    {
        Setting::put('currency', $request->validate(['currency' => ['required', Rule::in(self::CURRENCIES)]])['currency']);

        return back()->with('success', 'Devise enregistrée.');
    }

    private function expense(Request $request): array
    {
        return $request->validate(Expense::rules());
    }
}
