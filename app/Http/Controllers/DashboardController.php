<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Quote;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use App\Models\RecurringExpense;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /** Aujourd'hui: what is late or due, what just came in, and where the money stands this month. */
    public function index()
    {
        RecurringExpense::catchUp();
        $week = today()->addDays(7);

        // tasks and lead follow-ups in one list, as [kind, date, model]
        $agenda = Task::open()->whereNotNull('due_on')->whereDate('due_on', '<=', $week)->with('subject')->get()
            ->map(fn ($t) => ['kind' => 'task', 'date' => $t->due_on, 'model' => $t])
            ->concat(Lead::whereNotNull('next_follow_up_date')->whereDate('next_follow_up_date', '<=', $week)->get()
                ->map(fn ($l) => ['kind' => 'lead', 'date' => $l->next_follow_up_date, 'model' => $l]))
            ->sortBy(fn ($i) => $i['date']->format('Ymd'))->values();
        [$now, $later] = $agenda->partition(fn ($i) => $i['date']->lte(today()));

        $month = [today()->startOfMonth(), today()->endOfMonth()];

        return view('dashboard.index', [
            'now' => $now,
            'later' => $later,
            'someday' => Task::open()->whereNull('due_on')->count(),
            'newQuotes' => Quote::where('status', 'nouveau')->latest()->take(5)->get(),
            'newMessages' => Contact::important()->where('status', 'nouveau')->latest()->take(5)->get(),
            'deliveries' => Project::where('status', 'en_cours')->whereNotNull('due_on')->whereDate('due_on', '<=', today()->addDays(14))->orderBy('due_on')->get(),
            'income' => (float) Payment::whereBetween('paid_on', $month)->sum('amount'),
            'spent' => (float) Expense::whereBetween('spent_on', $month)->sum('amount'),
            'toReceive' => Project::where('status', '!=', 'annule')->withSum('payments', 'amount')->get()->sum('balance'),
            'subjects' => TaskController::subjects(),
        ]);
    }

    public function login()
    {
        return view('dashboard.login');
    }

    public function authenticate(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $remember = $request->has('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();
            
            // Store login state in session for permanent login
            if ($remember) {
                $request->session()->put('permanent_login', true);
            }
            
            return redirect()->intended('/dashboard');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        
        // Clear permanent login state
        $request->session()->forget('permanent_login');
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        
        return redirect('/');
    }
}
