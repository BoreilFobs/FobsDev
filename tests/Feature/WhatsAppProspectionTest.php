<?php

namespace Tests\Feature;

use App\Jobs\SendProspectionMessage;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use App\Services\Prospection;
use App\Services\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppProspectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(\App\Services\FirebaseService::class)->shouldIgnoreMissing(); // no push key in tests
        $this->actingAs(User::factory()->create());
        config(['services.evolution' => ['url' => 'https://evo.test', 'key' => 'cle-test', 'instance' => 'FobsDev'], 'services.gemini.key' => null]);
        Cache::flush();
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + ['company_name' => 'Studio Lumière', 'category' => 'photo', 'description' => 'Photographe de mariage', 'status' => 'not_touched', 'contact_phone' => '6 77 00 00 05']);
    }

    private function phone(string $state = 'open', array $more = []): void
    {
        Http::fake($more + ['evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => $state]]),
            'evo.test/instance/fetchInstances*' => Http::response([['connectionStatus' => $state, 'ownerJid' => '237690000000@s.whatsapp.net']])]);
    }

    public function test_numbers_are_read_the_cameroon_way(): void
    {
        $this->assertSame('237677000005', WhatsApp::number('6 77 00 00 05'));
        $this->assertSame('237677000005', WhatsApp::number('+237 677-00-00-05'));
        $this->assertSame('237677000005', WhatsApp::number('00237677000005'));
        $this->assertSame('33612345678', WhatsApp::number('+33 6 12 34 56 78'));
        $this->assertSame(WhatsApp::number('672097025'), WhatsApp::number('+237 672 09 70 25'));
        $this->assertSame('237672097025', WhatsApp::number('672 09 70 25 / 699 00 00 01')); // two numbers: the first
        $this->assertSame('23772097025', WhatsApp::number('72 09 70 25')); // written before 2014
        $this->assertSame(['237672097025', '23772097025'], WhatsApp::candidates('237672097025'));
        $this->assertSame(['237672097025', '23772097025'], WhatsApp::candidates('23772097025'));
        $this->assertSame(['33612345678'], WhatsApp::candidates('33612345678'));
        $this->assertSame('+237 672 09 70 25', WhatsApp::pretty('237672097025'));
        $this->assertNull(WhatsApp::number('12345'));
        $this->assertTrue(WhatsApp::samePhone('237677000005', '+237 6 77 00 00 05'));
        $this->assertFalse(WhatsApp::samePhone('677000005', '677000006'));
    }

    public function test_a_message_from_the_lead_page_is_sent_and_written_in_the_journal(): void
    {
        $this->phone('open', ['evo.test/message/sendText/*' => Http::response(['key' => ['id' => 'ABC']], 201)]);
        $lead = $this->lead();

        $this->get(route('dashboard.leads.show', $lead))->assertOk()->assertSee('Écrire sur WhatsApp')->assertSee('Bonjour Studio Lumière', false);
        $this->post(route('dashboard.leads.whatsapp', $lead), ['wa_text' => 'Bonjour, on en parle ?', 'follow_up_on' => today()->addDays(2)->toDateString()])
            ->assertSessionHas('success', 'Message envoyé sur WhatsApp.');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/message/sendText/FobsDev') && $r['number'] === '237677000005' && $r['text'] === 'Bonjour, on en parle ?' && $r->hasHeader('apikey', 'cle-test'));
        $lead->refresh();
        $this->assertSame(Lead::STATUS_EMAIL_SENT, $lead->status);
        $this->assertTrue($lead->next_follow_up_date->isSameDay(today()->addDays(2)));
        $this->assertSame('Envoyé : Bonjour, on en parle ?', $lead->activities()->sole()->body);
    }

    public function test_a_number_without_whatsapp_is_said_plainly_and_nothing_is_written(): void
    {
        $this->phone('open', ['evo.test/message/sendText/*' => Http::response(['status' => 400, 'response' => ['message' => [['exists' => false, 'number' => '237677000005']]]], 400)]);
        $lead = $this->lead();

        $this->from(route('dashboard.leads.show', $lead))->post(route('dashboard.leads.whatsapp', $lead), ['wa_text' => 'Bonjour'])
            ->assertSessionHasErrors(['wa_text' => 'Le numéro +237 677 00 00 05 n’a pas de compte WhatsApp (essayé aussi à l’ancien format, sans le 6 : +237 77 00 00 05). Vérifiez-le sur la fiche du prospect.']);

        // the old 8-digit number was tried too
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendText') && $r['number'] === '23777000005');
        $this->assertSame(0, Activity::count());
        $this->assertSame('not_touched', $lead->fresh()->status);
    }

    public function test_nothing_leaves_while_the_phone_is_not_linked(): void
    {
        $this->phone('close');
        $lead = $this->lead();

        $this->post(route('dashboard.leads.whatsapp', $lead), ['wa_text' => 'Bonjour'])->assertSessionHasErrors('wa_text');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'sendText'));
        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$lead->id], 'mode' => 'modele'])->assertSessionHasErrors('lead_ids');
    }

    public function test_a_reply_from_a_lead_lands_in_its_journal_and_other_chats_are_ignored(): void
    {
        $lead = $this->lead(['status' => Lead::STATUS_EMAIL_SENT, 'contact_phone' => '+237 677 00 00 05']);
        $other = $this->lead(['company_name' => 'Hôtel Sawa', 'category' => 'hotel', 'contact_phone' => '699000001']);
        Http::fake(['evo.test/chat/findMessages/*' => Http::response(['messages' => ['total' => 3, 'records' => []]])]); // the owner already writes to that private number
        $url = route('whatsapp.webhook', WhatsApp::webhookToken());
        $message = fn (string $jid, string $text, bool $fromMe = false, array $key = []) => ['event' => 'messages.upsert', 'instance' => 'FobsDev',
            'data' => ['key' => ['remoteJid' => $jid, 'fromMe' => $fromMe, 'id' => uniqid()] + $key, 'message' => ['conversation' => $text], 'messageTimestamp' => now()->timestamp]];

        $this->postJson($url, $message('237677000005@s.whatsapp.net', 'Oui, combien ça coûte ?'))->assertNoContent();
        $this->postJson($url, $message('237677000005@s.whatsapp.net', 'Oui, combien ça coûte ?'))->assertNoContent(); // delivered twice
        $this->postJson($url, $message('237655555555@s.whatsapp.net', 'Bonjour, c’est encore moi'))->assertNoContent(); // someone new to the leads, whom the number already wrote to
        $this->postJson($url, $message('237677000005@s.whatsapp.net', 'Envoyé depuis le téléphone', true))->assertNoContent();
        $this->postJson($url, $message('123456789@lid', 'Je suis intéressé', false, ['remoteJidAlt' => '237699000001@s.whatsapp.net']))->assertNoContent();
        $this->postJson(route('whatsapp.webhook', 'mauvais-jeton'), $message('237677000005@s.whatsapp.net', 'Faux'))->assertNotFound();

        $lead->refresh();
        $this->assertSame(Lead::STATUS_RESPONSE_RECEIVED, $lead->status);
        $this->assertTrue($lead->next_follow_up_date->isToday()); // shows in today's list
        // what the owner types on the phone itself goes in the journal too
        $this->assertSame(['Reçu : Oui, combien ça coûte ?', 'Envoyé par vous : Envoyé depuis le téléphone'], $lead->activities()->orderBy('id')->pluck('body')->all());
        $this->assertSame(['Reçu : Je suis intéressé'], $other->activities()->pluck('body')->all());
        $known = Lead::where('contact_phone', '+237 655 55 55 55')->sole();
        $this->assertSame(['Déjà en contact'], $known->tags);
        $this->assertSame(['Reçu : Bonjour, c’est encore moi'], $known->activities()->pluck('body')->all());
        $this->assertSame(4, Activity::count());
    }

    public function test_a_batch_leaves_spaced_out_and_numbers_without_whatsapp_are_said_at_once(): void
    {
        Queue::fake();
        // every number is on WhatsApp but Studio Fantôme's (its 9- and 8-digit forms both end in 000003)
        $this->phone('open', ['evo.test/chat/whatsappNumbers/*' => fn ($request) => Http::response(collect($request['numbers'])
            ->map(fn ($n) => ['exists' => ! str_ends_with($n, '000003'), 'jid' => "$n@s.whatsapp.net", 'number' => $n])->all())]);
        $leads = collect([$this->lead(), $this->lead(['company_name' => 'Hôtel Sawa', 'category' => 'hotel', 'contact_phone' => '699000001']), $this->lead(['company_name' => 'Chez Wou', 'category' => 'restaurant', 'contact_phone' => '699000002'])]);
        $ghost = $this->lead(['company_name' => 'Studio Fantôme', 'contact_phone' => '699000003']);

        $this->get(route('dashboard.whatsapp'))->assertOk()->assertSee('Studio Lumière')->assertSee('Relié')->assertDontSee('Pas de WhatsApp à ce numéro');
        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [...$leads->pluck('id'), $ghost->id], 'mode' => 'modele'])
            ->assertSessionHas('success')->assertSessionHas('error', 'Pas de compte WhatsApp, rien n’est programmé pour Studio Fantôme (+237 699 00 00 03). Vérifiez ce numéro sur sa fiche.')
            ->assertSessionHas('wa_since', Activity::max('id')); // the live follow-up starts after the note above

        $jobs = Queue::pushed(SendProspectionMessage::class);
        $this->assertSame($leads->pluck('id')->all(), $jobs->pluck('leadId')->all());
        $delays = $jobs->map(fn ($job) => $job->delay)->values();
        foreach ([1, 2] as $i) {
            $gap = $delays[$i - 1]->diffInSeconds($delays[$i]);
            $this->assertTrue($gap >= 40 && $gap <= 90, "gap $gap");
        }
        $this->assertStringStartsWith('Message WhatsApp non envoyé : Le numéro +237 699 00 00 03 n’a pas de compte WhatsApp', $ghost->activities()->sole()->body);
        $this->get(route('dashboard.whatsapp'))->assertSee('Pas de WhatsApp à ce numéro')->assertSee('Non envoyé');

        // alone, nothing is queued; a second batch waits behind the first
        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$ghost->id], 'mode' => 'modele'])->assertSessionHasErrors('lead_ids');
        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$leads[0]->id], 'mode' => 'modele']);
        $this->assertCount(4, Queue::pushed(SendProspectionMessage::class));
        $this->assertTrue(Queue::pushed(SendProspectionMessage::class)->last()->delay->gt($delays[2]));

        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => range(1, Prospection::BATCH + 1), 'mode' => 'modele'])->assertSessionHasErrors('lead_ids');
    }

    public function test_a_queued_message_uses_the_sector_text_and_a_failure_is_written_down(): void
    {
        $this->phone('open', ['evo.test/message/sendText/*' => Http::sequence()->push(['key' => ['id' => 'A']], 201)->push(['message' => 'Internal error'], 500)]);
        $lead = $this->lead(['category' => 'hotel', 'company_name' => 'Hôtel Sawa']);

        (new SendProspectionMessage($lead->id))->handle();
        $this->assertStringStartsWith('Envoyé : Bonjour Hôtel Sawa, je suis Boreil', $body = $lead->activities()->sole()->body);
        $this->assertStringContainsString('consulting.fobs.dev/realisations', $body);

        (new SendProspectionMessage($lead->id, 'Re-bonjour {entreprise}'))->handle();
        $this->assertSame('Message WhatsApp non envoyé : WhatsApp a refusé le message (erreur 500 de l’API : Internal error).', $lead->activities()->latest('id')->first()->body);
    }

    public function test_the_ai_writes_a_short_message_from_what_is_known_of_the_lead(): void
    {
        config(['services.gemini.key' => 'cle-ia']);
        $this->phone('open', ['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '« Bonjour Studio Lumière, je suis Boreil. »']]]]]])]);
        $lead = $this->lead();

        $this->from(route('dashboard.leads.show', $lead))->post(route('dashboard.leads.whatsappDraft', $lead))
            ->assertSessionHasInput('wa_text', 'Bonjour Studio Lumière, je suis Boreil.');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage') && $r->hasHeader('x-goog-api-key', 'cle-ia')
            && str_contains($prompt = $r['contents'][0]['parts'][0]['text'], 'Bonjour Studio Lumière, je suis Boreil, développeur web.')
            && str_contains($prompt, 'Photographe de mariage') && str_contains($prompt, '40 mots au plus') && str_contains($prompt, 'consulting.fobs.dev/realisations'));
    }

    public function test_a_send_that_times_out_says_the_message_may_have_left(): void
    {
        $this->phone('open', ['evo.test/message/sendText/*' => Http::failedConnection()]);
        $lead = $this->lead();

        $this->from(route('dashboard.leads.show', $lead))->post(route('dashboard.leads.whatsapp', $lead), ['wa_text' => 'Bonjour'])
            ->assertSessionHasErrors(['wa_text' => 'L’API WhatsApp n’a pas répondu en 40 secondes. Le message est peut-être parti : regardez dans WhatsApp avant de le renvoyer.']);
        $this->assertSame(0, Activity::count());
    }

    public function test_the_admin_follows_sends_replies_and_failures_as_they_happen(): void
    {
        $this->phone('open');
        $lead = $this->lead();
        $before = $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé : Bonjour', 'happened_at' => now()]);
        $this->get(route('dashboard.whatsapp'))->assertSee('data-wa-live', false)->assertSee('data-last="'.$before->id.'"', false)->assertSee('data-always', false);
        $this->get(route('dashboard.index'))->assertOk()->assertDontSee('data-wa-live', false); // nothing queued: no polling elsewhere

        $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Oui, combien ?', 'happened_at' => now()]);
        $lead->activities()->create(['type' => 'note', 'body' => 'Appel prévu', 'happened_at' => now()]);
        $lead->activities()->create(['type' => 'note', 'body' => 'Message WhatsApp non envoyé : Le téléphone n’est pas relié à fobs.dev.', 'happened_at' => now()]);

        $live = $this->getJson(route('dashboard.whatsapp.live', ['apres' => $before->id]))->assertOk()->json();
        $this->assertSame('open', $live['state']);
        $this->assertSame(0, $live['pending']['count']);
        $this->assertSame([['received', 'Oui, combien ?'], ['failed', 'Le téléphone n’est pas relié à fobs.dev.']], collect($live['events'])->map(fn ($e) => [$e['kind'], $e['text']])->all());
        $this->assertSame('Studio Lumière', $live['events'][0]['lead']);
        $this->assertSame([], $this->getJson(route('dashboard.whatsapp.live', ['apres' => $live['last']]))->json('events'));
    }

    public function test_sector_messages_can_be_edited_and_reset(): void
    {
        $lead = $this->lead();
        $this->put(route('dashboard.whatsapp.template', 'photo'), ['text' => 'Salut {entreprise}, on fait un site ?'])->assertSessionHas('success');
        $this->assertSame('Salut Studio Lumière, on fait un site ?', Prospection::draft($lead));

        $this->put(route('dashboard.whatsapp.template', 'photo'), ['text' => '']);
        $this->assertSame(Prospection::fill(Prospection::DEFAULTS['photo'], $lead), Prospection::draft($lead));
        $this->put(route('dashboard.whatsapp.template', 'inconnu'), ['text' => 'x'])->assertNotFound();
    }

    public function test_linking_the_first_time_creates_the_line_and_shows_a_qr_code(): void
    {
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['status' => 404], 404),
            'evo.test/instance/fetchInstances*' => Http::response(['status' => 404], 404),
            'evo.test/instance/create' => Http::response(['qrcode' => ['base64' => 'data:image/png;base64,QUJD', 'pairingCode' => null]], 201),
        ]);
        $this->get(route('dashboard.whatsapp', ['lier' => 1]))->assertOk()->assertSee('data:image/png;base64,QUJD', false)->assertSee('Appareils connectés');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/instance/create') && $r['instanceName'] === 'FobsDev'
            && $r['webhook']['url'] === route('whatsapp.webhook', WhatsApp::webhookToken()) && $r['webhook']['events'] === ['MESSAGES_UPSERT']);
    }

    public function test_linking_from_the_same_phone_gives_a_code_to_type(): void
    {
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'close']]),
            'evo.test/instance/fetchInstances*' => Http::response([['connectionStatus' => 'close']]),
            'evo.test/webhook/set/*' => Http::response([], 201),
            'evo.test/instance/connect/*' => Http::response(['pairingCode' => 'WZYEH1YY', 'code' => 'x', 'base64' => 'data:image/png;base64,QUJD']),
        ]);
        $this->get(route('dashboard.whatsapp', ['lier' => 1, 'numero' => '6 90 00 00 00']))->assertOk()->assertSee('WZYE-H1YY');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/instance/connect/FobsDev?number=237690000000'));
    }

    public function test_the_page_says_what_is_missing_when_whatsapp_is_not_set_up(): void
    {
        config(['services.evolution.url' => null]);
        $this->get(route('dashboard.whatsapp'))->assertOk()->assertSee('pas configurée');
        $this->get(route('dashboard.leads.show', $this->lead()))->assertOk()->assertDontSee('Écrire sur WhatsApp');
    }
}
