<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiAccessTest extends TestCase
{
    use RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(\App\Services\FirebaseService::class)->shouldIgnoreMissing(); // no push key in tests
        $this->actingAs(User::factory()->create());
        $this->post(route('dashboard.ai.generate'))->assertSessionHas('mcp_url');
        $this->url = session('mcp_url');
        auth()->logout(); // the assistant is never logged in
    }

    private function rpc(string $method, array $params = [], int $id = 1)
    {
        return $this->postJson($this->url, ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);
    }

    private function tool(string $name, array $args = []): array
    {
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => $args])->assertOk()->json('result');

        return [$result['isError'] ?? false, json_decode($result['content'][0]['text'], true) ?? $result['content'][0]['text']];
    }

    public function test_the_key_is_stored_hashed_and_a_wrong_key_finds_nothing(): void
    {
        $key = basename($this->url);
        $this->assertSame(hash('sha256', $key), Setting::get('mcp_key_hash'));
        $this->postJson(route('mcp', 'mauvaise-cle'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertNotFound();
        $this->get($this->url)->assertStatus(405);
    }

    public function test_the_handshake_and_tool_list_follow_the_protocol(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'fobsdev');
        $this->postJson($this->url, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);

        $names = collect($this->rpc('tools/list')->json('result.tools'))->pluck('name');
        $this->assertEqualsCanonicalizing([
            'today', 'tasks_by_project', 'list_tasks', 'list_sprints', 'add_sprint', 'update_sprint', 'list_projects', 'list_leads', 'list_quotes', 'list_messages', 'money_summary', 'list_portfolio', 'get',
            'add_task', 'update_task', 'add_project', 'update_project', 'add_payment', 'log_exchange', 'add_lead', 'update_lead', 'update_quote', 'update_message',
            'add_expense', 'update_expense', 'add_recurring_expense', 'update_recurring_expense', 'set_currency', 'add_portfolio_item', 'update_portfolio_item',
            'send_test_notification', 'delete', 'whatsapp_status', 'send_whatsapp', 'update_whatsapp_template', 'update_whatsapp_assistant', 'answer_whatsapp_assistant', 'start_whatsapp_conversation',
        ], $names->all());
        $tools = collect($this->rpc('tools/list')->json('result.tools'))->keyBy('name');
        $this->assertTrue($tools['today']['annotations']['readOnlyHint']);
        $this->assertTrue($tools['delete']['annotations']['destructiveHint']);
        $this->assertFalse($tools['add_task']['annotations']['destructiveHint']);
        $this->rpc('nope')->assertJsonPath('error.code', -32601);
    }

    public function test_the_assistant_writes_to_a_lead_on_whatsapp_through_the_queue(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        config(['services.evolution' => ['url' => 'https://evo.test', 'key' => 'k', 'instance' => 'FobsDev']]);
        \Illuminate\Support\Facades\Http::fake([
            'evo.test/instance/connectionState/*' => \Illuminate\Support\Facades\Http::response(['instance' => ['state' => 'open']]),
            'evo.test/instance/fetchInstances*' => \Illuminate\Support\Facades\Http::response([['connectionStatus' => 'open']]),
            'evo.test/chat/whatsappNumbers/*' => fn ($r) => \Illuminate\Support\Facades\Http::response(collect($r['numbers'])->map(fn ($n) => ['exists' => ! str_ends_with($n, '000009'), 'number' => $n])->all()),
        ]);
        $lead = \App\Models\Lead::create(['company_name' => 'Studio Lumière', 'category' => 'photo', 'description' => 'Photographe', 'status' => 'not_touched', 'contact_phone' => '677000005']);

        [, $status] = $this->tool('whatsapp_status');
        $this->assertSame('linked', $status['phone']);
        $this->assertSame('Studio Lumière', $status['to_contact'][0]['company']);

        [$err, $sent] = $this->tool('send_whatsapp', ['lead_id' => $lead->id, 'text' => 'Bonjour {entreprise}, un site pour vos galeries ?']);
        $this->assertFalse($err);
        $this->assertTrue($sent['queued']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendProspectionMessage::class, fn ($job) => $job->leadId === $lead->id && $job->text === 'Bonjour {entreprise}, un site pour vos galeries ?');

        $ghost = \App\Models\Lead::create(['company_name' => 'Studio Fantôme', 'category' => 'photo', 'description' => 'Photographe', 'status' => 'not_touched', 'contact_phone' => '699000009']);
        [$err, $refused] = $this->tool('send_whatsapp', ['lead_id' => $ghost->id]);
        $this->assertTrue($err);
        $this->assertStringContainsString('no WhatsApp account', json_encode($refused));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendProspectionMessage::class, 1);

        [, $template] = $this->tool('update_whatsapp_template', ['category' => 'photo', 'text' => 'Salut {entreprise}']);
        $this->assertSame('Salut {entreprise}', $template['text']);
    }

    public function test_the_assistant_adds_and_completes_work(): void
    {
        [$err, $lead] = $this->tool('add_lead', ['company_name' => 'Pressing Royal', 'contact_phone' => '690000000', 'next_follow_up_date' => today()->toDateString()]);
        $this->assertFalse($err);
        $id = $lead['added']['id'];

        [, $task] = $this->tool('add_task', ['title' => 'Envoyer la maquette', 'due_on' => today()->toDateString(), 'about' => "lead:$id"]);
        $this->assertTrue($task['added']['added_by_ai']);
        $this->assertSame('ia', Task::first()->source);

        [, $day] = $this->tool('today');
        $this->assertCount(1, $day['tasks_due']);
        $this->assertSame('Pressing Royal', $day['lead_follow_ups'][0]['company']);

        $this->tool('log_exchange', ['about' => "lead:$id", 'type' => 'appel', 'body' => 'Rappeler lundi', 'follow_up_on' => today()->addDays(3)->toDateString()]);
        $this->assertTrue(Lead::find($id)->last_contact_date->isToday());

        $this->tool('update_task', ['id' => $task['added']['id'], 'done' => true]);
        $this->assertSame(0, Task::open()->count());

        $this->tool('add_expense', ['label' => 'Forfait internet', 'amount' => 15000, 'category' => 'internet']);
        [, $money] = $this->tool('money_summary');
        $this->assertEquals(15000, $money['spent']);
        $this->assertSame(1, Expense::count());
    }

    public function test_the_assistant_runs_a_project_from_lead_to_paid(): void
    {
        [, $internal] = $this->tool('add_project', ['title' => 'FobsSMS v3']);
        $this->assertTrue($internal['added']['internal']);
        $this->tool('add_task', ['title' => 'Écrire la page tarifs', 'about' => 'project:'.$internal['added']['id']]);

        $lead = Lead::create(['company_name' => 'Hôtel du Lac', 'description' => '', 'category' => 'other', 'status' => 'rdv_booked', 'priority' => 'high', 'contact_person' => 'Mme Ngo', 'estimated_value' => 300000]);
        [, $client] = $this->tool('add_project', ['lead_id' => $lead->id, 'due_on' => today()->addWeek()->toDateString()]);
        $this->assertSame('Mme Ngo', $client['added']['client']);
        $this->assertEquals(300000, $client['added']['price']);
        $this->assertSame('contract_signed', $lead->fresh()->status);
        $pid = $client['added']['id'];

        [, $board] = $this->tool('tasks_by_project');
        // projects in progress first, the nearest delivery first, then the ones with no date
        $this->assertSame(['Site de Hôtel du Lac', 'FobsSMS v3', 'Sans projet'], array_column($board['groups'], 'title'));
        $this->assertSame('Écrire la page tarifs', $board['groups'][1]['open_tasks'][0]['title']);

        [, $paid] = $this->tool('add_payment', ['project_id' => $pid, 'amount' => 100000, 'method' => 'mobile_money']);
        $this->assertSame('R-'.today()->year.'-001', $paid['added']['number']);
        $this->assertEquals(200000, $paid['added']['project_balance']);
        $this->tool('update_project', ['id' => $pid, 'status' => 'livre']);
        $this->assertSame('website_delivered', $lead->fresh()->status);

        $quote = \App\Models\Quote::create(['full_name' => 'Paul Mbida', 'email' => 'paul@exemple.cm', 'phone' => '690000001', 'city' => 'Douala', 'country' => 'Cameroun', 'project_type' => 'site_web', 'project_description' => 'Site vitrine', 'budget' => '250k_500k', 'deadline' => '1_mois', 'status' => 'nouveau']);
        [, $q] = $this->tool('update_quote', ['id' => $quote->id, 'status' => 'devis_envoye', 'admin_notes' => 'Envoyé par WhatsApp']);
        $this->assertSame('devis_envoye', $q['updated']['status']);

        $msg = \App\Models\Contact::create(['name' => 'Awa', 'email' => 'awa@exemple.cm', 'subject' => 'Site', 'message' => 'Bonjour', 'status' => 'nouveau']);
        [, $read] = $this->tool('get', ['type' => 'message', 'id' => $msg->id]);
        $this->assertSame('lu', $read['message']['status']);
        $this->tool('update_message', ['id' => $msg->id, 'status' => 'repondu']);
        $this->assertSame('repondu', $msg->fresh()->status);

        [, $ads] = $this->tool('add_recurring_expense', ['label' => 'Publicité Facebook', 'amount' => 2000, 'category' => 'publicite', 'frequency' => 'jour', 'starts_on' => today()->subDays(2)->toDateString()]);
        $this->assertEquals(6000, $ads['added']['counted_so_far']);
        [, $paused] = $this->tool('update_recurring_expense', ['id' => $ads['added']['id'], 'active' => false]);
        $this->assertFalse($paused['updated']['active']);
        [, $cur] = $this->tool('set_currency', ['currency' => '€']);
        $this->assertSame('€', $cur['currency']);
    }

    public function test_the_assistant_plans_a_sprint_with_detailed_tickets(): void
    {
        [, $p] = $this->tool('add_project', ['title' => 'FobsSMS v3']);
        $pid = $p['added']['id'];
        [, $sp] = $this->tool('add_sprint', ['project_id' => $pid, 'goal' => 'Paiement en ligne']);
        $this->assertSame('Sprint 1', $sp['added']['name']);
        $this->assertSame(today()->addDays(13)->toDateString(), $sp['added']['ends_on']);

        [$err, $t] = $this->tool('add_task', ['title' => 'Brancher Mobile Money', 'notes' => 'API de test d’abord', 'type' => 'fonctionnalite', 'priority' => 'haute',
            'estimate' => 6, 'sprint_id' => $sp['added']['id'], 'checklist' => [['text' => 'Créer la table'], ['text' => 'Tester']]]);
        $this->assertFalse($err, is_string($t) ? $t : '');
        $this->assertSame(['project:'.$pid.' FobsSMS v3', '0/2', 'a_faire'], [$t['added']['about'], $t['added']['sub_tasks'], $t['added']['status']]);

        [, $u] = $this->tool('update_task', ['id' => $t['added']['id'], 'status' => 'en_cours', 'checklist' => [['text' => 'Créer la table', 'done' => true], ['text' => 'Tester', 'done' => false]]]);
        $this->assertSame(['en_cours', '1/2'], [$u['updated']['status'], $u['updated']['sub_tasks']]);
        [, $list] = $this->tool('list_tasks', ['status' => 'en_cours', 'sprint' => (string) $sp['added']['id']]);
        $this->assertCount(1, $list['tasks']);

        [, $sprints] = $this->tool('list_sprints', ['project_id' => $pid]);
        $this->assertTrue($sprints['sprints'][0]['current']);
        [, $closed] = $this->tool('update_sprint', ['id' => $sp['added']['id'], 'close' => true]);
        $this->assertSame(['termine', 1], [$closed['updated']['state'], $closed['unfinished_tasks_moved']]);
        $this->assertNull(Task::first()->sprint_id);
    }

    public function test_deleting_and_images_are_guarded(): void
    {
        [, $p] = $this->tool('add_project', ['title' => 'Refonte', 'client_name' => 'Client X', 'amount' => 50000]);
        $this->tool('add_task', ['title' => 'Maquette', 'about' => 'project:'.$p['added']['id']]);
        $this->tool('log_exchange', ['about' => 'project:'.$p['added']['id'], 'type' => 'note', 'body' => 'Démarrage']);
        $this->tool('add_payment', ['project_id' => $p['added']['id'], 'amount' => 10000, 'method' => 'especes']);
        [$err, $gone] = $this->tool('delete', ['type' => 'project', 'id' => $p['added']['id']]);
        $this->assertFalse($err);
        $this->assertStringContainsString('Refonte', $gone['deleted']);
        $this->assertSame(0, Task::count() + \App\Models\Activity::count() + \App\Models\Payment::count());

        $base = ['title' => 'Essai', 'category' => 'Web', 'description' => 'X'];
        foreach (['http://exemple.com/a.png', 'https://127.0.0.1/a.png', 'https://10.0.0.5/a.png', 'https://localhost/a.png'] as $url) {
            [$err, $text] = $this->tool('add_portfolio_item', $base + ['main_image_url' => $url]);
            $this->assertTrue($err, $url);
            $this->assertStringContainsString($url, $text);
        }
        $this->assertSame(0, \App\Models\PortfolioItem::count());
    }

    public function test_bad_input_comes_back_as_a_tool_error_and_saves_nothing(): void
    {
        [$err, $text] = $this->tool('add_task', ['title' => 'X', 'about' => 'lead:999']);
        $this->assertTrue($err);
        $this->assertStringContainsString('No lead with id 999', $text);

        [$err] = $this->tool('add_expense', ['label' => 'X', 'amount' => -5, 'category' => 'publicite']);
        $this->assertTrue($err);
        $this->assertSame(0, Task::count() + Expense::count());
    }

    public function test_the_assistant_labels_leads_and_sets_up_the_whatsapp_assistant(): void
    {
        [$error, $added] = $this->tool('add_lead', ['company_name' => 'Pressing Royal', 'tags' => ['Urgent', ' Site  vitrine ', 'Urgent']]);
        $this->assertFalse($error);
        $this->assertSame(['Urgent', 'Site vitrine'], $added['added']['tags']);
        $this->tool('add_lead', ['company_name' => 'Chez Wou']);

        [, $found] = $this->tool('list_leads', ['tag' => 'Site vitrine']);
        $this->assertSame(['Pressing Royal'], collect($found['leads'])->pluck('company')->all());

        [, $updated] = $this->tool('update_lead', ['id' => $added['added']['id'], 'tags' => []]);
        $this->assertArrayNotHasKey('tags', $updated['updated']);

        [$error, $settings] = $this->tool('update_whatsapp_assistant', ['ads' => false, 'others' => false, 'follow_ups' => true, 'follow_up_hours' => 6, 'follow_up_days' => 2, 'opens' => 9, 'closes' => 19, 'notes' => 'Pas de logos.', 'labels' => ['Chaud', 'Froid']]);
        $this->assertFalse($error);
        $this->assertFalse($settings['answers_ad_contacts']);
        $this->assertFalse($settings['answers_other_new_contacts']);
        $this->assertSame('6 hours after its last unanswered message, then 2 days later', $settings['follow_ups']);
        $this->assertSame('from 9:00 to 19:00 Cameroon time', $settings['hours']);
        $this->assertSame(['Chaud', 'Froid'], $settings['labels']);
        $this->assertSame('Pas de logos.', $settings['notes']);
        [$error] = $this->tool('update_whatsapp_assistant', ['opens' => 20]);
        $this->assertTrue($error); // after the closing hour

        // the conversations, latest first, with who answers
        $wou = Lead::where('company_name', 'Chez Wou')->sole();
        $wou->update(['assistant' => true]);
        $wou->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Bonjour', 'happened_at' => now()]);
        Lead::where('company_name', 'Pressing Royal')->sole()->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé : Bonjour', 'happened_at' => now()->subHour()]);
        [, $status] = $this->tool('whatsapp_status');
        $this->assertSame([['Chez Wou', 'assistant'], ['Pressing Royal', 'owner']], collect($status['conversations'])->map(fn ($c) => [$c['name'], $c['answered_by']])->all());

        // answering its question, as the owner does by WhatsApp
        $wou->update(['assistant_question' => 'Faites-vous les logos ?']);
        [$error, $answered] = $this->tool('answer_whatsapp_assistant', ['lead_id' => $wou->id, 'text' => 'Non, pas de logos.']);
        $this->assertFalse($error);
        $this->assertStringContainsString('Noté dans la conversation de Chez Wou', $answered['result']); // the assistant is off here: noted only
        $this->assertNull($wou->fresh()->assistant_question);
        $this->assertSame('Réponse de Boreil : Non, pas de logos.', $wou->activities()->reorder('id', 'desc')->value('body'));
    }

    public function test_a_revoked_key_stops_working(): void
    {
        $this->actingAs(User::first())->delete(route('dashboard.ai.revoke'));
        $this->rpc('ping')->assertNotFound();
    }
}
