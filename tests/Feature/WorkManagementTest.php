<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\RecurringExpense;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WorkManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(\App\Services\FirebaseService::class)->shouldIgnoreMissing(); // no push key in tests
        $this->actingAs(User::factory()->create());
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + ['company_name' => 'Boulangerie Akwa', 'category' => 'restaurant', 'description' => 'Pas de site', 'status' => 'not_touched']);
    }

    public function test_every_admin_page_renders(): void
    {
        $lead = $this->lead();
        $project = Project::create(['title' => 'Site vitrine', 'client_name' => 'Akwa', 'amount' => 300000, 'lead_id' => $lead->id]);
        $payment = $project->payments()->create(['amount' => 100000, 'paid_on' => today(), 'method' => 'mobile_money']);
        Task::create(['title' => 'Envoyer la maquette', 'due_on' => today()->subDay(), 'subject_type' => 'project', 'subject_id' => $project->id]);

        foreach ([
            route('dashboard.index'), route('dashboard.tasks.index'), route('dashboard.leads.index'), route('dashboard.leads.board'),
            route('dashboard.leads.show', $lead), route('dashboard.leads.create', ['company_name' => 'X']), route('dashboard.projects.index'),
            route('dashboard.projects.create', ['lead' => $lead->id]), route('dashboard.projects.show', $project), route('dashboard.projects.edit', $project),
            route('dashboard.payments.receipt', $payment), route('dashboard.accounting.index'), route('dashboard.accounting.index', ['mois' => 'pas-une-date']),
            route('dashboard.contacts.index'), route('dashboard.ai'), route('dashboard.tasks.index', ['vue' => 'date']), route('dashboard.tasks.group', 'projet-'.$project->id), route('dashboard.tasks.group', 'prospect-'.$lead->id), route('dashboard.tasks.group', 'sans-projet'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_receipts_are_numbered_per_year_and_the_balance_follows(): void
    {
        $project = Project::create(['title' => 'Site', 'client_name' => 'Akwa', 'amount' => 300000]);
        $this->post(route('dashboard.payments.store', $project), ['amount' => 100000, 'paid_on' => today()->toDateString(), 'method' => 'especes'])->assertRedirect();
        $this->post(route('dashboard.payments.store', $project), ['amount' => 50000, 'paid_on' => today()->toDateString(), 'method' => 'virement'])->assertRedirect();

        $year = today()->year;
        $this->assertSame(["R-$year-001", "R-$year-002"], \App\Models\Payment::orderBy('id')->pluck('number')->all());
        $this->assertEquals(150000, Project::withSum('payments', 'amount')->find($project->id)->balance);

        $this->post(route('dashboard.payments.store', $project), ['amount' => 1000, 'paid_on' => today()->addDay()->toDateString(), 'method' => 'especes'])
            ->assertSessionHasErrors('paid_on');
    }

    public function test_a_daily_cost_writes_one_expense_per_day_once(): void
    {
        RecurringExpense::create(['label' => 'Publicité Facebook', 'category' => 'publicite', 'amount' => 2000, 'frequency' => 'jour', 'next_on' => today()->subDays(4), 'active' => true]);

        RecurringExpense::catchUp();
        RecurringExpense::catchUp();

        $this->assertSame(5, Expense::count());
        $this->assertEquals(10000, Expense::sum('amount'));
        $this->assertTrue(RecurringExpense::first()->next_on->isTomorrow());
    }

    public function test_the_add_expense_window_records_a_one_off_or_a_recurring_cost(): void
    {
        $this->post(route('dashboard.expenses.store'), ['kind' => 'une-fois', 'label' => 'Nom de domaine', 'amount' => 8000, 'category' => 'hebergement', 'spent_on' => today()->toDateString(),
            'frequency' => 'mois', 'starts_on' => today()->toDateString()])->assertRedirect();
        $this->assertSame([1, 0], [Expense::count(), RecurringExpense::count()]);

        $this->post(route('dashboard.expenses.store'), ['kind' => 'recurrente', 'label' => 'Abonnement Envato', 'amount' => 10500, 'category' => 'logiciels', 'frequency' => 'mois',
            'starts_on' => today()->startOfMonth()->toDateString(), 'spent_on' => today()->toDateString()])->assertRedirect();
        $this->assertSame(1, RecurringExpense::count());
        $this->assertEquals(18500, Expense::sum('amount')); // this month's Envato is counted at once

        // a mistake reopens the window with the kind kept
        $this->from(route('dashboard.accounting.index'))->post(route('dashboard.expenses.store'), ['kind' => 'recurrente', 'label' => '', 'amount' => 5, 'category' => 'logiciels', 'frequency' => 'mois', 'starts_on' => today()->toDateString()])
            ->assertSessionHasErrors('label');
        $this->get(route('dashboard.accounting.index'))->assertSee('data-open', false)->assertSee('id="kind-recurring" value="recurrente" checked', false);
    }

    public function test_monthly_totals_put_each_row_in_its_month(): void
    {
        $project = Project::create(['title' => 'Site', 'amount' => 0]);
        foreach (['2026-01-31', '2026-02-01', '2026-02-28', '2025-12-31', '2027-01-01'] as $day) {
            $project->payments()->create(['amount' => 1000, 'paid_on' => $day, 'method' => 'especes']);
        }
        $this->assertSame([1000.0, 2000.0, 0.0], array_slice(monthly_totals(\App\Models\Payment::query(), 'paid_on', Carbon::parse('2026-01-15'), 12, 'amount'), 0, 3));
        $this->assertSame(3.0, array_sum(monthly_totals(\App\Models\Payment::query(), 'paid_on', Carbon::parse('2026-01-01'), 12)));
    }

    public function test_a_recurring_cost_stops_at_its_end_date(): void
    {
        RecurringExpense::create(['label' => 'Hébergement', 'category' => 'hebergement', 'amount' => 5000, 'frequency' => 'mois', 'next_on' => today()->subMonths(3), 'ends_on' => today()->subMonth(), 'active' => true]);

        RecurringExpense::catchUp();

        $this->assertSame(3, Expense::count());
        $this->assertFalse(RecurringExpense::first()->active);
    }

    public function test_a_call_on_a_lead_records_the_contact_and_the_next_follow_up(): void
    {
        $lead = $this->lead(['next_follow_up_date' => today()->subDays(2)]);
        $next = today()->addWeek()->toDateString();

        $this->post(route('dashboard.activities.store', ['lead', $lead->id]), ['type' => 'appel', 'body' => 'Intéressé', 'happened_on' => today()->toDateString(), 'follow_up_on' => $next])
            ->assertRedirect();

        $lead->refresh();
        $this->assertSame($next, $lead->next_follow_up_date->toDateString());
        $this->assertTrue($lead->last_contact_date->isToday());
        $this->assertSame(1, $lead->activities()->count());
    }

    public function test_a_signed_project_moves_its_lead_forward_but_never_back(): void
    {
        $lead = $this->lead(['status' => 'rdv_booked']);
        $this->post(route('dashboard.projects.store'), ['title' => 'Site', 'client_name' => 'Akwa', 'amount' => 200000, 'status' => 'en_cours', 'lead_id' => $lead->id])->assertRedirect();
        $this->assertSame('contract_signed', $lead->fresh()->status);

        $done = $this->lead(['status' => 'website_delivered']);
        $this->post(route('dashboard.projects.store'), ['title' => 'Site 2', 'client_name' => 'Akwa', 'amount' => 1, 'status' => 'en_cours', 'lead_id' => $done->id]);
        $this->assertSame('website_delivered', $done->fresh()->status);
    }

    public function test_tasks_are_added_ticked_and_tied_to_a_lead(): void
    {
        $lead = $this->lead();
        $this->post(route('dashboard.tasks.store'), ['title' => 'Rappeler', 'due_on' => today()->toDateString(), 'subject' => "lead:{$lead->id}"])->assertRedirect();

        $task = Task::first();
        $this->assertTrue($task->subject->is($lead));
        $this->assertSame(1, Task::dueBy(today())->count());

        $this->patch(route('dashboard.tasks.toggle', $task))->assertRedirect();
        $this->assertNotNull($task->fresh()->done_at);
        $this->assertSame(0, Task::open()->count());

        $this->post(route('dashboard.tasks.store'), ['title' => 'X', 'subject' => 'user:1'])->assertSessionHasErrors('subject');
    }

    public function test_money_is_written_the_french_way(): void
    {
        Carbon::setTestNow('2026-12-20');
        $this->assertSame("1\u{202F}250\u{202F}000\u{00A0}FCFA", money(1250000));
        $this->assertSame('Aujourd’hui', day_label(today()));
        $this->assertSame('En retard, hier', day_label(today()->subDay()));
    }

    public function test_a_task_status_and_its_done_date_agree(): void
    {
        $task = Task::create(['title' => 'Maquette']);
        $this->assertSame('a_faire', $task->status);
        $task->update(['status' => 'fait']);
        $this->assertNotNull($task->done_at);
        $task->update(['status' => 'en_revue']);
        $this->assertNull($task->done_at);
        $task->update(['done_at' => now()]); // the tick on a task line
        $this->assertSame('fait', $task->status);
        $this->assertSame('fait', Task::create(['title' => 'Déjà fait', 'done_at' => now()])->status);
    }

    public function test_a_sprint_plans_detailed_tasks_and_closes(): void
    {
        $project = \App\Models\Project::create(['title' => 'FobsSMS v3', 'amount' => 0, 'status' => 'en_cours']);
        $this->post(route('dashboard.sprints.store', $project), ['name' => 'Sprint 1', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(), 'goal' => 'Paiement en ligne'])->assertRedirect();
        $sprint = $project->sprints()->first();
        $this->assertTrue($sprint->is($project->currentSprint()));

        // the full form: a sprint puts the task in its project
        $this->post(route('dashboard.tasks.store'), ['detailed' => 1, 'title' => 'Brancher Mobile Money', 'notes' => 'Avec l’API de test', 'status' => 'en_cours', 'priority' => 'haute', 'type' => 'fonctionnalite', 'estimate' => '6.5', 'sprint_id' => $sprint->id, 'subject' => '', 'new_items' => "Créer la table\nTester sur un téléphone"])
            ->assertRedirect(\App\Http\Controllers\TaskController::groupUrl($project));
        $task = Task::where('title', 'Brancher Mobile Money')->first();
        $this->assertSame(['project', $project->id, 'en_cours', '0/2'], [$task->subject_type, (int) $task->subject_id, $task->status, $task->checklist_progress]);
        $this->assertSame('6,5 h', $task->estimate_label);

        $this->put(route('dashboard.tasks.checklist', $task), ['items' => [['text' => 'Créer la table', 'done' => 1], ['text' => '', 'done' => 0]], 'new_items' => 'Écrire la doc'])->assertRedirect();
        $this->assertSame([['text' => 'Créer la table', 'done' => true], ['text' => 'Écrire la doc', 'done' => false]], $task->fresh()->checklist);

        $this->put(route('dashboard.tasks.update', $task), ['status' => 'en_revue'])->assertRedirect(); // an arrow on the board
        $this->assertSame('en_revue', $task->fresh()->status);
        $this->assertSame('Brancher Mobile Money', $task->fresh()->title);

        $board = route('dashboard.tasks.group', 'projet-'.$project->id);
        foreach ([route('dashboard.tasks.show', $task), $board, $board.'?vue=liste'] as $url) {
            $this->get($url)->assertOk()->assertSee('Brancher Mobile Money', false);
        }
        $this->get($board.'?sprint=backlog')->assertOk()->assertDontSee('Brancher Mobile Money', false);
        $this->get(route('dashboard.tasks.create', ['sprint' => $sprint->id]))->assertOk()->assertSee('<option value="'.$sprint->id.'" selected', false);
        $this->get(route('dashboard.tasks.index'))->assertOk()->assertSee('FobsSMS v3', false);
        $this->get($board.'?sprint=999')->assertNotFound();

        // moved to another project, the task leaves the sprint
        $other = \App\Models\Project::create(['title' => 'Autre', 'amount' => 0, 'status' => 'en_cours']);
        $done = Task::create(['title' => 'Fini', 'sprint_id' => $sprint->id, 'status' => 'fait']);
        $this->patch(route('dashboard.sprints.close', $sprint), ['move_to' => ''])->assertRedirect();
        $this->assertNull($task->fresh()->sprint_id); // unfinished: back to the backlog
        $this->assertSame($sprint->id, $done->fresh()->sprint_id);
        $this->assertNotNull($sprint->fresh()->closed_at);
        $done->update(['subject_type' => 'project', 'subject_id' => $other->id]);
        $this->assertNull($done->fresh()->sprint_id);
    }
}
