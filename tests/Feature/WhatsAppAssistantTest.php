<?php

namespace Tests\Feature;

use App\Http\Controllers\WhatsAppController;
use App\Jobs\AssistantFollowUp;
use App\Jobs\AssistantReply;
use App\Jobs\SendProspectionMessage;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\Assistant;
use App\Services\Prospection;
use App\Services\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppAssistantTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = '237699112233';

    private const FRIEND = '237655000999'; // someone the owner already wrote to from the business number

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(\App\Services\FirebaseService::class)->shouldIgnoreMissing(); // no push key in tests
        $this->actingAs(User::factory()->create());
        config(['services.evolution' => ['url' => 'https://evo.test', 'key' => 'cle-test', 'instance' => 'FobsDev'], 'services.gemini.key' => 'cle-ia', 'services.gemini.model' => 'modele-test']);
        Cache::flush();
        Setting::put('assistant.enabled', '1');
        Setting::put('assistant.owner_phone', self::OWNER);
        Setting::put('assistant.followups', '0'); // the queue runs jobs at once here: the follow-up tests switch them on
        $this->travelTo(Carbon::parse('2026-12-22 10:00', Assistant::TIMEZONE));
    }

    /** Evolution and Gemini stand-ins; each decision is one answer of the AI, in order; sends get ids A1, A2… */
    private function fake(array ...$decisions): void
    {
        $ai = Http::sequence();
        foreach ($decisions as $d) {
            $ai->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($d + ['messages' => [], 'resume' => ''])]]]]]]);
        }
        $sent = Http::sequence();
        foreach (range(1, 9) as $n) {
            $sent->push(['key' => ['id' => "A$n"]], 201);
        }
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/instance/fetchInstances*' => Http::response([['connectionStatus' => 'open', 'ownerJid' => '237690000000@s.whatsapp.net']]),
            'evo.test/chat/whatsappNumbers/*' => fn (Request $r) => Http::response(collect($r['numbers'])->map(fn ($n) => ['exists' => true, 'jid' => "$n@s.whatsapp.net", 'number' => $n])->all()),
            'evo.test/message/sendText/*' => $sent,
            'evo.test/instance/setPresence/*' => fn (Request $r) => Http::response(['presence' => $r['presence']], 201),
            'evo.test/chat/markMessageAsRead/*' => Http::response(['read' => 'success'], 201),
            'evo.test/chat/sendPresence/*' => Http::response(['presence' => 'composing'], 201),
            'evo.test/chat/findMessages/*' => fn (Request $r) => Http::response(['messages' => ['total' => $r['where']['key']['remoteJid'] === self::FRIEND.'@s.whatsapp.net' ? 2 : 0, 'records' => []]]),
            'generativelanguage.googleapis.com/*' => $ai,
        ]);
    }

    private function webhook(string $number, string $text, array $data = []): void
    {
        $this->postJson(route('whatsapp.webhook', WhatsApp::webhookToken()), ['event' => 'messages.upsert', 'instance' => 'FobsDev', 'data' => array_replace_recursive([
            'key' => ['remoteJid' => "$number@s.whatsapp.net", 'fromMe' => false, 'id' => uniqid()], 'message' => ['conversation' => $text], 'messageTimestamp' => now()->timestamp,
        ], $data)])->assertNoContent();
    }

    private function fromAd(string $name): array
    {
        return ['pushName' => $name, 'contextInfo' => ['conversionSource' => 'FB_Ads', 'externalAdReply' => ['title' => 'Votre site web pro — Devis gratuit', 'sourceType' => 'ad']]];
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + ['company_name' => 'Le Bon Goût', 'category' => 'restaurant', 'description' => 'Restaurant à Douala', 'status' => Lead::STATUS_EMAIL_SENT, 'contact_phone' => '677000011', 'assistant' => true]);
    }

    private function sentTo(string $number): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'sendText') && $r['number'] === $number)->map(fn ($pair) => $pair[0]['text'])->values()->all();
    }

    public function test_someone_from_the_facebook_ad_becomes_a_lead_and_gets_an_answer(): void
    {
        $this->fake(['action' => 'repondre', 'messages' => ['Bonjour Mireille, merci pour votre message. Quelle est votre activité ?'], 'resume' => 'Contact de la publicité']);

        $this->webhook('237655123456', 'Bonjour ! Puis-je obtenir plus d’informations à ce sujet ?', $this->fromAd('Mireille'));

        $lead = Lead::sole();
        $this->assertSame('Mireille', $lead->company_name);
        $this->assertSame('+237 655 12 34 56', $lead->contact_phone);
        $this->assertSame(Prospection::FROM_AD.' « Votre site web pro — Devis gratuit ».', $lead->description);
        $this->assertSame(['Publicité Facebook'], $lead->tags);
        $this->assertSame(Lead::STATUS_RESPONSE_RECEIVED, $lead->status);
        $this->assertTrue($lead->assistant);
        $this->assertSame(['Reçu : Bonjour ! Puis-je obtenir plus d’informations à ce sujet ?', 'Envoyé par l’assistant : Bonjour Mireille, merci pour votre message. Quelle est votre activité ?'],
            $lead->activities()->orderBy('id')->pluck('body')->all());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sendText') && $r['number'] === '237655123456' && $r['delay'] > 1200); // "typing…" first
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'cliqué sur ta publicité'));

        // a European number from the ad is a lead too, but the owner answers it
        $this->webhook('393331234567', 'Buongiorno', $this->fromAd('Giulia'));
        $giulia = Lead::where('company_name', 'Giulia')->sole();
        $this->assertFalse($giulia->assistant);
        $this->assertSame(['Reçu : Buongiorno'], $giulia->activities()->pluck('body')->all());
    }

    public function test_someone_new_who_writes_on_their_own_becomes_a_lead_and_gets_an_answer(): void
    {
        $this->fake(
            ['action' => 'repondre', 'messages' => ['Bonjour Paul, merci pour votre message. Je suis Boreil, développeur web. Que puis-je faire pour vous ?']],
            ['action' => 'repondre', 'messages' => ['Oui, avec plaisir. Que puis-je faire pour vous ?']],
        );

        // found the number on the site: no ad, never written to
        $this->webhook('237655123456', 'Bonjour', ['pushName' => 'Paul', 'contextInfo' => ['entryPointConversionSource' => 'phone_number_hyperlink']]);
        $lead = Lead::sole();
        $this->assertSame(Prospection::FROM_CHAT.' (par votre numéro, touché sur une page).', $lead->description);
        $this->assertSame(['Contact WhatsApp'], $lead->tags);
        $this->assertTrue($lead->assistant);
        $this->assertSame(['Bonjour Paul, merci pour votre message. Je suis Boreil, développeur web. Que puis-je faire pour vous ?'], $this->sentTo('237655123456'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'écrit de lui-même'));

        // a group stays private
        $this->postJson(route('whatsapp.webhook', WhatsApp::webhookToken()), ['event' => 'messages.upsert', 'data' => ['key' => ['remoteJid' => '120363000000000001@g.us', 'participant' => '237655777777@s.whatsapp.net', 'fromMe' => false, 'id' => uniqid()], 'message' => ['conversation' => 'Bonjour le groupe'], 'messageTimestamp' => now()->timestamp]])->assertNoContent();
        $this->assertSame(1, Lead::count());

        // someone the number already wrote to is a lead too, sorted apart, and answered without a cold introduction
        $this->webhook(self::FRIEND, 'Bonsoir, tu peux m’aider ?');
        $known = Lead::latest('id')->first();
        $this->assertSame(Prospection::FROM_KNOWN.'.', $known->description);
        $this->assertSame(['Déjà en contact'], $known->tags);
        $this->assertSame(['Oui, avec plaisir. Que puis-je faire pour vous ?'], $this->sentTo(self::FRIEND));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'vous aviez déjà échangé avant'));

        // with the switch off they still become leads, for the owner to answer
        Setting::put('assistant.others', '0');
        $this->webhook('237655222222', 'Bonjour');
        $this->assertSame(3, Lead::count());
        $this->assertFalse(Lead::latest('id')->first()->assistant);
        $this->assertSame([], $this->sentTo('237655222222'));
    }

    public function test_every_message_is_read_and_older_leads_are_answered_unless_the_owner_stopped_it(): void
    {
        $this->fake(['action' => 'repondre', 'messages' => ['Bonjour, merci pour votre retour. Quelle est votre activité ?']]);
        $older = $this->lead(['assistant' => false]); // contacted before the assistant existed
        $stopped = $this->lead(['company_name' => 'Chez Wou', 'contact_phone' => '677000022', 'assistant' => false]);
        Assistant::pause($stopped, 'vous l’avez mis en pause.');

        $this->webhook('237677000011', 'Oui je suis intéressé');
        $this->assertTrue($older->refresh()->assistant);
        $this->assertSame(['Bonjour, merci pour votre retour. Quelle est votre activité ?'], $this->sentTo('237677000011'));

        $this->webhook('237677000022', 'Bonjour');
        $this->assertFalse($stopped->refresh()->assistant);
        $this->assertSame([], $this->sentTo('237677000022'));

        // a view-once photo, a button answer and an unknown kind of message all count; a reaction does not
        $post = fn (array $message) => $this->postJson(route('whatsapp.webhook', WhatsApp::webhookToken()), ['event' => 'messages.upsert', 'data' => ['key' => ['remoteJid' => '237677000022@s.whatsapp.net', 'fromMe' => false, 'id' => uniqid()], 'message' => $message, 'messageTimestamp' => now()->timestamp]])->assertNoContent();
        $post(['viewOnceMessageV2' => ['message' => ['imageMessage' => ['mimetype' => 'image/jpeg']]]]);
        $post(['buttonsResponseMessage' => ['selectedDisplayText' => 'Je veux un devis']]);
        $post(['eventMessage' => ['name' => 'Rendez-vous'], 'messageContextInfo' => []]);
        $post(['reactionMessage' => ['text' => '👍']]);
        $this->assertSame(['Reçu : Bonjour', 'Reçu : [photo]', 'Reçu : Je veux un devis', 'Reçu : [message]'],
            $stopped->activities()->where('type', 'whatsapp')->orderBy('id')->pluck('body')->all());
    }

    public function test_the_conversations_page_shows_each_thread_and_who_answers(): void
    {
        $this->fake();
        $ai = $this->lead(['company_name' => 'Le Bon Goût']);
        $ai->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Bonjour, c’est combien un site ?', 'happened_at' => now()->subMinutes(5)]);
        $ai->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé par l’assistant : Un site vitrine commence à 100 000 FCFA.', 'happened_at' => now()->subMinutes(4)]);
        $ai->activities()->create(['type' => 'note', 'body' => 'Étiquettes ajoutées par l’assistant : Site vitrine', 'happened_at' => now()->subMinutes(4)]);
        $ai->activities()->create(['type' => 'note', 'body' => 'Appel prévu jeudi', 'happened_at' => now()->subMinutes(3)]);
        $waiting = $this->lead(['company_name' => 'Hôtel Sawa', 'contact_phone' => '677000012', 'assistant_question' => 'Faites-vous les sites en anglais ?']);
        $waiting->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Vous faites l’anglais ?', 'happened_at' => now()->subMinutes(2)]);
        $this->lead(['company_name' => 'Sans message', 'contact_phone' => '677000013']);

        $this->get(route('dashboard.conversations'))->assertOk()
            ->assertSeeInOrder(['Hôtel Sawa', 'Question pour vous', 'Le Bon Goût', 'L’IA répond'])
            ->assertDontSee('Sans message')
            ->assertSee('Vous faites l’anglais ?')->assertSee('L’IA vous a posé une question'); // the latest thread opens on a wide screen
        $this->get(route('dashboard.conversations', ['lead' => $ai->id]))->assertOk()
            ->assertSeeInOrder(['Bonjour, c’est combien un site ?', 'Un site vitrine commence à 100 000 FCFA.', 'IA, ', 'Étiquettes ajoutées : Site vitrine'])
            ->assertDontSee('Appel prévu jeudi'); // only what belongs to the conversation
        $this->get(route('dashboard.conversations', ['filtre' => 'ia']))->assertOk()->assertSee('Le Bon Goût')->assertDontSee('Hôtel Sawa');

        // writing from the page sends it; the assistant carries on (only its switch or « stop » stops it)
        $this->from(route('dashboard.conversations', ['lead' => $ai->id]))->post(route('dashboard.leads.whatsapp', $ai), ['wa_text' => 'Je vous appelle demain.'])
            ->assertRedirect(route('dashboard.conversations', ['lead' => $ai->id]));
        $this->assertSame(['Je vous appelle demain.'], $this->sentTo('237677000011'));
        $this->assertTrue($ai->fresh()->assistant);
    }

    public function test_answering_shows_the_number_online_and_reads_the_messages_first(): void
    {
        $lead = $this->lead();
        $this->fake(['action' => 'repondre', 'messages' => ['Un site vitrine commence à 100 000 FCFA. Quelle est votre activité ?']]);

        $this->webhook('237677000011', 'Bonjour, c’est combien ?', ['key' => ['id' => 'M1', 'remoteJid' => '1234567890@lid', 'remoteJidAlt' => '237677000011@s.whatsapp.net']]);

        $calls = Http::recorded()->map(fn ($pair) => $pair[0])->filter(fn (Request $r) => str_contains($r->url(), 'evo.test/') && ! str_contains($r->url(), 'connectionState') && ! str_contains($r->url(), 'fetchInstances'))->values();
        $this->assertStringContainsString('setPresence', $calls[0]->url());
        $this->assertSame('available', $calls[0]['presence']);
        $this->assertStringContainsString('markMessageAsRead', $calls[1]->url());
        $this->assertSame([['remoteJid' => '237677000011@s.whatsapp.net', 'fromMe' => false, 'id' => 'M1']], $calls[1]['readMessages']); // a phone address: Evolution skips private ids
        // "typing…" goes to the private id they write from, or WhatsApp does not show it; then the message, without a second wait
        $typing = $calls[$calls->count() - 2];
        $this->assertStringContainsString('chat/sendPresence', $typing->url());
        $this->assertSame(['1234567890@lid', 'composing'], [$typing['number'], $typing['presence']]);
        $this->assertGreaterThanOrEqual(1500, $typing['delay']);
        $this->assertStringContainsString('sendText', $calls->last()->url());
        $this->assertSame(0, $calls->last()['delay']);
        $this->assertNull(Cache::get("whatsapp.unread.{$lead->id}"));
    }

    public function test_the_number_is_online_during_its_hours_only(): void
    {
        $this->fake();
        $presences = fn () => Http::recorded(fn (Request $r) => str_contains($r->url(), 'setPresence'))->map(fn ($pair) => $pair[0]['presence'])->values()->all();

        Assistant::presence();
        Assistant::presence(); // said again: back online after a reconnection
        $this->travelTo(Carbon::parse('2026-12-22 23:00', Assistant::TIMEZONE));
        Assistant::presence();
        Assistant::presence(); // offline is said once, so it never overrides the phone at night
        $this->assertSame(['available', 'available', 'unavailable'], $presences());

        $this->travelTo(Carbon::parse('2026-12-23 09:00', Assistant::TIMEZONE));
        Setting::put('assistant.enabled', null);
        Assistant::presence(true); // switched off: offline
        $this->assertSame('unavailable', last($presences()));
        $this->assertSame(1, collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($e) => $e->description === 'whatsapp-presence')->count());
    }

    public function test_a_silent_lead_is_followed_up_the_same_day_then_days_later(): void
    {
        Setting::put('assistant.followups', null); // on: 4 hours, then 3 days
        Queue::fake([AssistantFollowUp::class]);
        $lead = $this->lead();
        $this->fake(
            ['action' => 'repondre', 'messages' => ['Un site vitrine commence à 100 000 FCFA. Quelle est votre activité ?']],
            ['action' => 'repondre', 'messages' => ['Vous avez pu y réfléchir ?']],
            ['action' => 'repondre', 'messages' => ['Êtes-vous toujours intéressé par un site ?']],
        );
        $this->webhook('237677000011', 'Bonjour, c’est combien ?');
        $answer = $lead->activities()->where('body', 'like', 'Envoyé par l’assistant : %')->sole();

        $first = Queue::pushed(AssistantFollowUp::class)->sole();
        $this->assertSame([$lead->id, $answer->id, 1], [$first->leadId, $first->after, $first->step]);
        $this->assertSame('14:00', $first->delay->timezone(Assistant::TIMEZONE)->format('H:i'));

        $this->travelTo($first->delay);
        $first->handle();
        $this->assertSame(['Un site vitrine commence à 100 000 FCFA. Quelle est votre activité ?', 'Vous avez pu y réfléchir ?'], $this->sentTo('237677000011'));
        $relance = $lead->activities()->where('body', Assistant::FOLLOW_UP.'Vous avez pu y réfléchir ?')->sole();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'Relance-le en douceur'));

        $last = Queue::pushed(AssistantFollowUp::class)->last();
        $this->assertSame([$relance->id, 2], [$last->after, $last->step]);
        $this->assertSame('2026-12-25 14:00', $last->delay->timezone(Assistant::TIMEZONE)->format('Y-m-d H:i'));
        $this->travelTo($last->delay);
        $last->handle();
        $this->assertSame('Êtes-vous toujours intéressé par un site ?', last($this->sentTo('237677000011')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'Toi (Boreil), une relance : Vous avez pu y réfléchir ?'));
        $this->assertCount(2, Queue::pushed(AssistantFollowUp::class)); // two follow-ups, never a third
        $this->get(route('dashboard.conversations', ['lead' => $lead->id]))->assertOk()->assertSee('IA, relance');
    }

    public function test_a_follow_up_gives_way_to_an_answer_and_waits_for_its_hours(): void
    {
        Setting::put('assistant.followups', null);
        Queue::fake([AssistantFollowUp::class]);
        $this->fake();
        $lead = $this->lead();
        $ours = $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé par l’assistant : Quelle est votre activité ?', 'happened_at' => now()]);

        // it answered in between: nothing more
        $answered = $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Je suis restaurateur', 'happened_at' => now()]);
        (new AssistantFollowUp($lead->id, $ours->id, 1))->handle();
        $this->assertSame([], $this->sentTo('237677000011'));
        $answered->delete();

        // after its hours: it waits for the morning
        $this->travelTo(Carbon::parse('2026-12-22 23:30', Assistant::TIMEZONE));
        (new AssistantFollowUp($lead->id, $ours->id, 1))->handle();
        $this->assertSame('08', Queue::pushed(AssistantFollowUp::class)->sole()->delay->timezone(Assistant::TIMEZONE)->format('H'));

        // the same day has gone by: straight to the last follow-up, days after the message
        $this->travelTo(Carbon::parse('2026-12-23 10:30', Assistant::TIMEZONE));
        (new AssistantFollowUp($lead->id, $ours->id, 1))->handle();
        $last = Queue::pushed(AssistantFollowUp::class)->last();
        $this->assertSame([2, '2026-12-25 10:00'], [$last->step, $last->delay->timezone(Assistant::TIMEZONE)->format('Y-m-d H:i')]);
        $this->assertSame([], $this->sentTo('237677000011'));
    }

    public function test_a_doubt_goes_to_the_owner_and_the_conversation_goes_on_until_the_answer_comes(): void
    {
        $lead = $this->lead();
        $this->fake(
            ['action' => 'demander', 'messages' => ['Je vérifie pour l’application et je reviens vers vous. Pour quand vous la faut-il ?'], 'question' => 'Faites-vous les applications iPhone ?', 'resume' => 'Restaurant qui veut une application'],
            ['action' => 'repondre', 'messages' => ['Très bien. Avez-vous déjà votre logo ?']],
            ['action' => 'demander', 'messages' => ['Je vérifie et je reviens vers vous.'], 'question' => 'Quel prix pour la livraison à domicile ?'],
            ['action' => 'repondre', 'messages' => ['Oui, je fais aussi les applications iPhone.']],
            ['action' => 'repondre', 'messages' => ['La livraison est comprise dans la boutique.']],
        );
        $this->webhook('237677000011', 'Vous faites aussi les applications iPhone ?');

        $lead->refresh();
        $this->assertSame('Faites-vous les applications iPhone ?', $lead->assistant_question);
        $this->assertSame('A2', $lead->assistant_question_id); // A1 went to the lead
        $this->assertStringContainsString("Question sur Le Bon Goût (#{$lead->id})", $this->sentTo(self::OWNER)[0]);
        $this->assertStringContainsString("ou commencez par #{$lead->id}", $this->sentTo(self::OWNER)[0]);

        // the lead writes again: it answers, with the question still waiting
        $this->webhook('237677000011', 'Pour le mois prochain');
        $this->assertSame('Très bien. Avez-vous déjà votre logo ?', last($this->sentTo('237677000011')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], "TU ATTENDS LA RÉPONSE DE BOREIL À\nFaites-vous les applications iPhone ?"));

        // a second doubt adds up
        $this->webhook('237677000011', 'Et la livraison à domicile, combien ?');
        $this->assertSame("Faites-vous les applications iPhone ?\nQuel prix pour la livraison à domicile ?", $lead->fresh()->assistant_question);

        // the owner answers the first question by its number, without quoting: thanked, and the lead gets the answer
        $this->webhook(self::OWNER, "#{$lead->id} Oui, Android et iPhone");
        $this->assertSame("Merci, je m’en sers pour répondre à Le Bon Goût (#{$lead->id}).", last($this->sentTo(self::OWNER)));
        $this->assertSame('Oui, je fais aussi les applications iPhone.', last($this->sentTo('237677000011')));
        $this->assertContains('Réponse de Boreil : Oui, Android et iPhone', $lead->activities()->pluck('body')->all());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], 'Boreil t’a répondu, sers-t’en) : Oui, Android et iPhone')
            && str_contains($r['contents'][0]['parts'][0]['text'], 'Boreil vient de te répondre'));

        // then quotes the older question message: it still finds the lead
        $this->webhook(self::OWNER, '', ['message' => ['conversation' => null, 'extendedTextMessage' => ['text' => 'Livraison comprise', 'contextInfo' => ['stanzaId' => 'A2']]]]);
        $this->assertSame('La livraison est comprise dans la boutique.', last($this->sentTo('237677000011')));
        $this->assertNull($lead->fresh()->assistant_question);
        $this->assertTrue($lead->fresh()->assistant);
    }

    public function test_the_owner_can_inform_the_assistant_about_any_lead_by_its_number(): void
    {
        $lead = $this->lead();
        $paused = $this->lead(['company_name' => 'Chez Wou', 'contact_phone' => '677000033', 'assistant' => false]);
        $this->fake(['action' => 'repondre', 'messages' => ['Bonne nouvelle : je peux vous livrer le site avant le 15.']]);

        $this->webhook(self::OWNER, "#{$lead->id} Je peux livrer avant le 15, dis-le-lui");
        $this->assertSame(['Bonne nouvelle : je peux vous livrer le site avant le 15.'], $this->sentTo('237677000011'));

        $this->webhook(self::OWNER, "#{$paused->id} Il paie en deux fois");
        $this->assertStringContainsString('Noté dans la conversation de Chez Wou', last($this->sentTo(self::OWNER)));
        $this->assertSame([], $this->sentTo('237677000033'));
        $this->assertSame('Réponse de Boreil : Il paie en deux fois', $paused->activities()->reorder('id', 'desc')->value('body'));

        $this->webhook(self::OWNER, '#9999 Bonjour');
        $this->assertSame('Je ne trouve pas le prospect #9999.', last($this->sentTo(self::OWNER)));
    }

    public function test_the_owner_can_take_the_conversation_back(): void
    {
        $lead = $this->lead(['assistant_question' => 'Quel prix pour 3 pages ?', 'assistant_question_id' => 'Q9', 'assistant_asked_at' => now()]);
        $this->fake();

        $this->webhook(self::OWNER, "#{$lead->id} stop");

        $lead->refresh();
        $this->assertFalse($lead->assistant);
        $this->assertNull($lead->assistant_question);
        $this->assertContains('Assistant en pause : vous reprenez la conversation.', $lead->activities()->pluck('body')->all());
    }

    public function test_a_message_typed_on_the_phone_goes_in_the_journal_and_the_assistant_carries_on(): void
    {
        $lead = $this->lead();
        $this->fake();

        Cache::put('whatsapp.sent.SENT1', true); // a message fobs.dev sent, coming back from the phone
        $this->webhook('237677000011', 'Message de l’assistant', ['key' => ['fromMe' => true, 'id' => 'SENT1']]);
        $this->assertSame(0, $lead->activities()->count());
        $this->assertTrue($lead->refresh()->assistant);

        $this->webhook('237677000011', 'Je vous appelle demain', ['key' => ['fromMe' => true, 'id' => 'PHONE1']]);
        $lead->refresh();
        $this->assertTrue($lead->assistant);
        $this->assertSame(['Envoyé par vous : Je vous appelle demain'], $lead->activities()->orderBy('id')->pluck('body')->all());
    }

    public function test_a_lead_ready_for_a_call_is_handed_over(): void
    {
        $lead = $this->lead();
        $this->fake(
            ['action' => 'passer_la_main', 'messages' => ['Avec plaisir, je vous appelle dans la journée.'], 'question' => 'Il veut être appelé demain matin.', 'resume' => 'Restaurant prêt pour un site vitrine'],
            ['action' => 'repondre', 'messages' => ['Je reviens vers vous très vite. Vous préférez le matin ?']],
        );

        $this->webhook('237677000011', 'Vous pouvez m’appeler demain ?');

        $this->assertTrue($lead->refresh()->assistant);
        $this->assertContains('Passé à Boreil : Il veut être appelé demain matin.', $lead->activities()->pluck('body')->all());
        $owner = $this->sentTo(self::OWNER)[0];
        $this->assertStringContainsString("Je continue de lui répondre en attendant. « #{$lead->id} stop »", $owner);
        $this->assertStringStartsWith("À vous : Le Bon Goût (#{$lead->id}), +237 677 00 00 11", $owner);
        $this->assertStringContainsString('Il veut être appelé demain matin.', $owner);
        $this->assertStringContainsString(route('dashboard.leads.show', $lead), $owner);

        // it still answers the next message, knowing it handed over
        $this->webhook('237677000011', 'Alors, vous m’appelez quand ?');
        $this->assertSame('Je reviens vers vous très vite. Vous préférez le matin ?', last($this->sentTo('237677000011')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && str_contains($r['contents'][0]['parts'][0]['text'], '(Tu as passé la main à Boreil, il prend la suite) : Il veut être appelé demain matin.'));
    }

    public function test_it_only_writes_during_its_hours_and_waits_for_the_lead_to_stop_typing(): void
    {
        Setting::put('assistant.opens', '9');
        Setting::put('assistant.closes', '18');
        $this->assertFalse(Assistant::open(Carbon::parse('2026-12-22 18:30', Assistant::TIMEZONE)));
        $this->assertSame(9, Assistant::slot(Carbon::parse('2026-12-22 18:30', Assistant::TIMEZONE))->timezone(Assistant::TIMEZONE)->hour);
        $this->assertTrue(Assistant::open(Carbon::parse('2026-12-22 09:05', Assistant::TIMEZONE)));
        Setting::put('assistant.opens', null);
        Setting::put('assistant.closes', null);

        $lead = $this->lead();
        $received = $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Bonsoir', 'happened_at' => now()]);
        Queue::fake();
        Assistant::schedule($lead, $received); // in its hours: within the minute
        Queue::assertPushed(AssistantReply::class, fn (AssistantReply $job) => now()->diffInSeconds($job->delay) >= 8 && now()->diffInSeconds($job->delay) <= 20);
        $this->travelTo(Carbon::parse('2026-12-22 23:10', Assistant::TIMEZONE));
        Queue::fake();

        Assistant::schedule($lead, $received);
        Queue::assertPushed(AssistantReply::class, function (AssistantReply $job) {
            $at = Carbon::instance($job->delay)->timezone(Assistant::TIMEZONE);

            return $at->isSameDay(Carbon::parse('2026-12-23', Assistant::TIMEZONE)) && $at->hour === 8;
        });

        // a turn that comes due at night waits for the morning
        Queue::fake();
        (new AssistantReply($lead->id, $received->id))->handle();
        Queue::assertPushed(AssistantReply::class, fn (AssistantReply $job) => Carbon::instance($job->delay)->timezone(Assistant::TIMEZONE)->hour === 8);

        // in the day, an older turn steps aside when the lead wrote again
        $this->travelTo(Carbon::parse('2026-12-23 10:00', Assistant::TIMEZONE));
        $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Et aussi…', 'happened_at' => now()]);
        Http::fake();
        (new AssistantReply($lead->id, $received->id))->handle();
        Http::assertNothingSent();
    }

    public function test_a_failure_is_tried_again_once_then_told_to_the_owner_and_the_assistant_carries_on(): void
    {
        $lead = $this->lead();
        $ai = Http::sequence()
            ->push(['error' => ['message' => 'quota']], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode(['action' => 'repondre', 'messages' => ['Bonjour, quelle est votre activité ?'], 'resume' => ''])]]]]]])
            ->push(['error' => ['message' => 'quota']], 429)
            ->push(['error' => ['message' => 'quota']], 429);
        Http::fake([
            'evo.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            'evo.test/instance/fetchInstances*' => Http::response([['connectionStatus' => 'open', 'ownerJid' => '237690000000@s.whatsapp.net']]),
            'evo.test/message/sendText/*' => Http::response(['key' => ['id' => 'A1']], 201),
            'evo.test/instance/setPresence/*' => Http::response([], 201),
            'evo.test/chat/markMessageAsRead/*' => Http::response([], 201),
            'generativelanguage.googleapis.com/*' => $ai,
        ]);

        // the AI fails once: tried again, it answers
        $this->webhook('237677000011', 'Bonjour');
        $this->assertSame(['Bonjour, quelle est votre activité ?'], $this->sentTo('237677000011'));
        $this->assertSame([], $this->sentTo(self::OWNER));

        // it fails twice: the owner is told, and the assistant stays on for the next message
        $this->webhook('237677000011', 'Vous êtes là ?');
        $this->assertTrue($lead->refresh()->assistant);
        $this->assertContains(WhatsAppController::FAILED.'L’IA n’a pas pu écrire le message (quota).', $lead->activities()->pluck('body')->all());
        $this->assertStringStartsWith("Je n’ai pas pu répondre à Le Bon Goût (#{$lead->id})", $this->sentTo(self::OWNER)[0]);
    }

    public function test_a_new_lead_gets_a_conversation_opened_by_the_assistant_who_sells_and_follows_up(): void
    {
        Setting::put('assistant.followups', null);
        $this->fake(['action' => 'repondre', 'messages' => ['Je crée des sites pour les hôtels : vos clients réservent en direct, sans commission. Comment recevez-vous vos réservations aujourd’hui ?']]);
        Queue::fake([SendProspectionMessage::class, AssistantFollowUp::class]);

        // "Créer et lancer la discussion avec l'IA"
        $this->get(route('dashboard.leads.create'))->assertSee('Créer et lancer la discussion avec l’IA');
        $this->post(route('dashboard.leads.store'), ['company_name' => 'Hôtel Akwa', 'category' => 'hotel', 'description' => 'Hôtel à Douala', 'status' => Lead::STATUS_NOT_TOUCHED, 'contact_phone' => '677000033', 'start' => 1])
            ->assertRedirect(route('dashboard.leads.show', $lead = Lead::sole()))->assertSessionHas('success');
        $this->assertTrue($lead->refresh()->assistant);
        $job = Queue::pushed(SendProspectionMessage::class)->sole();
        $this->assertSame([$lead->id, Assistant::opener()], [$job->leadId, $job->text]);

        // the same button on the page of a lead nobody has written to
        $quiet = $this->lead(['assistant' => false, 'status' => Lead::STATUS_NOT_TOUCHED]);
        $this->get(route('dashboard.leads.show', $quiet))->assertSee('Lancer la discussion avec l’IA');
        $this->from(route('dashboard.leads.show', $quiet))->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$quiet->id], 'mode' => 'conversation'])
            ->assertRedirect(route('dashboard.leads.show', $quiet));
        $this->assertTrue($quiet->refresh()->assistant);

        // the first message leaves; nobody answers: it follows up with why it writes, for an hotel
        $job->handle();
        $this->assertSame(['Bonjour', 'J’espère que vous allez bien.'], $this->sentTo('237677000033')); // two messages
        $this->get(route('dashboard.leads.show', $lead))->assertDontSee('Lancer la discussion avec l’IA');
        $followUp = Queue::pushed(AssistantFollowUp::class)->sole();
        $this->assertSame([$lead->id, 1], [$followUp->leadId, $followUp->step]);
        $this->travelTo($followUp->delay);
        $followUp->handle();
        $this->assertSame('Je crée des sites pour les hôtels : vos clients réservent en direct, sans commission. Comment recevez-vous vos réservations aujourd’hui ?', last($this->sentTo('237677000033')));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage')
            && str_contains($prompt = $r['contents'][0]['parts'][0]['text'], 'Il n’a pas répondu à ton premier message')
            && str_contains($prompt, 'arguments de son secteur') && str_contains($prompt, 'Hôtel : les réservations en direct')
            && str_contains($prompt, 'pose d’abord les questions du devis. Ensuite, comprends son projet'));

        // and from the AI access
        $mcp = $this->lead(['company_name' => 'Salon Belle', 'contact_phone' => '677000044', 'assistant' => false]);
        Queue::fake([SendProspectionMessage::class]);
        $this->assertSame(Assistant::opener(), app(\App\Services\McpTools::class)->all()['start_whatsapp_conversation'][2](['lead_id' => $mcp->id])['first_message']);
        $this->assertTrue($mcp->refresh()->assistant);
        Queue::assertPushed(SendProspectionMessage::class, fn ($job) => $job->leadId === $mcp->id);
    }

    public function test_a_batch_can_open_with_the_gentle_message_and_hand_over_to_the_assistant(): void
    {
        $this->fake();
        Queue::fake();
        $douala = $this->lead(['assistant' => false, 'status' => Lead::STATUS_NOT_TOUCHED]);
        $milan = $this->lead(['company_name' => 'Trattoria Milano', 'assistant' => false, 'status' => Lead::STATUS_NOT_TOUCHED, 'contact_phone' => '+39 333 123 4567']);

        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$douala->id, $milan->id], 'mode' => 'conversation'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'Trattoria Milano'));

        $this->assertTrue($douala->refresh()->assistant);
        $this->assertFalse($milan->refresh()->assistant);
        Queue::assertPushed(SendProspectionMessage::class, 1);
        Queue::assertPushed(SendProspectionMessage::class, fn ($job) => $job->leadId === $douala->id && $job->text === Assistant::OPENER);

        Setting::put('assistant.enabled', null);
        $this->post(route('dashboard.whatsapp.batch'), ['lead_ids' => [$douala->id], 'mode' => 'conversation'])->assertSessionHasErrors('lead_ids');
    }

    public function test_the_assistant_page_saves_its_settings(): void
    {
        $this->fake();
        $put = fn (array $data) => $this->put(route('dashboard.assistant.update'), $data + ['ads' => '1', 'opens' => '8', 'closes' => '22']);

        $put(['enabled' => '1', 'owner_phone' => ''])->assertSessionHasErrors('owner_phone');
        $put(['enabled' => '1', 'owner_phone' => '+237 690 00 00 00'])->assertSessionHasErrors('owner_phone'); // the linked number
        $put(['enabled' => '1', 'owner_phone' => '6 99 44 55 66', 'opener' => 'Bonjour {entreprise}, j’espère que vous allez bien.'])->assertSessionHasNoErrors();
        $this->assertTrue(Assistant::enabled());
        $this->assertSame('237699445566', Assistant::ownerPhone());
        $this->assertSame('Bonjour {entreprise}, j’espère que vous allez bien.', Assistant::opener());

        $put(['enabled' => '0', 'owner_phone' => '699445566', 'opener' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(Assistant::enabled());
        $this->assertSame(Assistant::OPENER, Assistant::opener());

        // the other settings: the ad contacts, the hours, what it must know, the labels
        $put(['enabled' => '1', 'owner_phone' => '699445566', 'ads' => '0', 'opens' => '9', 'closes' => '18',
            'notes' => 'Le paiement se fait en deux fois.', 'tags' => "  Chaud \nBoutique   en ligne\n\nChaud\n"])->assertSessionHasNoErrors();
        $this->assertFalse(Assistant::forAds());
        $this->assertSame([9, 18], Assistant::hours());
        $this->assertSame('Le paiement se fait en deux fois.', Assistant::notes());
        $this->assertSame(['Chaud', 'Boutique en ligne'], Assistant::tags());
        $this->assertStringContainsString('Le paiement se fait en deux fois.', Assistant::prompt($this->lead()));
        $put(['enabled' => '1', 'owner_phone' => '699445566', 'opens' => '18', 'closes' => '9'])->assertSessionHasErrors('closes');
        $put(['enabled' => '1', 'owner_phone' => '699445566', 'tags' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], Assistant::tags()); // no labels: it puts none
        $this->assertTrue(Assistant::forAds());
        $this->assertSame([8, 22], Assistant::hours());
        $this->assertNull(Assistant::followUps());
        $put(['enabled' => '1', 'owner_phone' => '699445566', 'followups' => '1', 'followup_hours' => '6', 'followup_days' => '2'])->assertSessionHasNoErrors();
        $this->assertSame([6, 2], Assistant::followUps());
        $put(['enabled' => '1', 'owner_phone' => '699445566', 'followups' => '1', 'followup_hours' => '5'])->assertSessionHasErrors('followup_hours');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'setPresence') && $r['presence'] === 'available'); // saved during its hours: online at once

        $waiting = $this->lead(['company_name' => 'Pressing Royal', 'contact_phone' => '677000022', 'assistant_question' => 'Faites-vous les logos ?', 'assistant_asked_at' => now()]);
        $this->get(route('dashboard.assistant'))->assertOk()->assertSee('Votre numéro personnel')->assertSee('Ce qu’il doit savoir')
            ->assertSee('Faites-vous les logos ?')->assertSee('Arrêter l’assistant pour Le Bon Goût', false);
        $this->lead(['company_name' => 'Chez Wou', 'contact_phone' => '677000033', 'assistant' => false, 'status' => Lead::STATUS_NOT_TOUCHED]); // the send window shows when someone is to contact
        $this->get(route('dashboard.whatsapp'))->assertOk()->assertSee('Régler l’assistant', false)->assertSee('puis l’assistant mène la conversation', false);
    }

    public function test_the_assistant_labels_the_lead_as_the_conversation_goes(): void
    {
        $lead = $this->lead(['tags' => ['Urgent']]);
        $this->fake(['action' => 'repondre', 'messages' => ['Très bien. Vous avez déjà vos photos ?'], 'etiquettes' => ['Boutique en ligne', 'Urgent', 'Inventée']]);

        $this->webhook('237677000011', 'Il me faut une boutique en ligne avant la fin du mois');

        $this->assertSame(['Urgent', 'Boutique en ligne'], $lead->refresh()->tags); // only labels from the list, none twice
        $this->assertContains('Étiquettes ajoutées par l’assistant : Boutique en ligne', $lead->activities()->pluck('body')->all());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage')
            && $r['generationConfig']['responseSchema']['properties']['etiquettes']['items']['enum'] === Assistant::TAGS
            && str_contains($r['contents'][0]['parts'][0]['text'], 'Déjà posées : Urgent'));
    }

    public function test_ad_contacts_wait_for_the_owner_when_their_switch_is_off(): void
    {
        Setting::put('assistant.ads', '0');
        $this->fake();

        $this->webhook('237655123456', 'Bonjour, c’est pour le site', $this->fromAd('Mireille'));

        $this->assertFalse(Lead::sole()->assistant);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') || str_contains($r->url(), 'sendText'));
    }

    public function test_labels_are_added_and_removed_on_the_lead_page_and_filter_the_list(): void
    {
        $this->fake(); // the lead page asks WhatsApp's state
        $lead = $this->lead();
        $other = $this->lead(['company_name' => 'Chez Wou', 'contact_phone' => '677000033']);

        $this->patch(route('dashboard.leads.tags', $lead), ['add' => '  Devis à préparer '])->assertRedirect(route('dashboard.leads.show', $lead).'#etiquettes');
        $this->patch(route('dashboard.leads.tags', $lead), ['add' => 'Rappeler lundi']);
        $this->patch(route('dashboard.leads.tags', $lead), ['add' => 'Rappeler lundi']);
        $this->assertSame(['Devis à préparer', 'Rappeler lundi'], $lead->refresh()->tags);
        $this->get(route('dashboard.leads.show', $lead))->assertOk()->assertSee('Retirer l’étiquette Rappeler lundi', false);

        $this->get(route('dashboard.leads.index', ['tag' => 'Rappeler lundi']))->assertOk()->assertSee('Le Bon Goût')->assertDontSee('Chez Wou');

        $this->patch(route('dashboard.leads.tags', $lead), ['remove' => 'Devis à préparer']);
        $this->patch(route('dashboard.leads.tags', $lead), ['remove' => 'Rappeler lundi']);
        $this->assertNull($lead->refresh()->tags);
        $this->assertNull($other->refresh()->tags);
    }

    public function test_the_lead_page_switches_the_assistant_for_that_lead(): void
    {
        $this->fake(['action' => 'repondre', 'messages' => ['Bonjour, je reviens vers vous.']]);
        $lead = $this->lead(['assistant' => false]);
        $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Reçu : Bonjour ?', 'happened_at' => now()]);

        $this->get(route('dashboard.leads.show', $lead))->assertSee('Laisser l’assistant répondre');
        $this->patch(route('dashboard.leads.assistant', $lead), ['on' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($lead->refresh()->assistant);
        $this->assertSame(['Bonjour, je reviens vers vous.'], $this->sentTo('237677000011')); // the waiting lead is answered

        $this->patch(route('dashboard.leads.assistant', $lead), ['on' => 0]);
        $this->assertFalse($lead->refresh()->assistant);

        $milan = $this->lead(['company_name' => 'Trattoria Milano', 'assistant' => false, 'contact_phone' => '+39 333 123 4567']);
        $this->patch(route('dashboard.leads.assistant', $milan), ['on' => 1])->assertSessionHasErrors('assistant');
    }

    public function test_the_prompt_holds_only_real_facts_and_follows_where_the_lead_comes_from(): void
    {
        $cold = $this->lead();
        $ad = $this->lead(['company_name' => 'Mireille', 'description' => Prospection::FROM_AD.' « Votre site web pro — Devis gratuit ».', 'contact_phone' => '655123456']);

        foreach ([$cold, $ad] as $lead) {
            $prompt = Assistant::prompt($lead);
            $this->assertStringContainsString('Sites vitrines dès 100 000 FCFA', $prompt);
            $this->assertStringContainsString('https://consulting.fobs.dev/realisations/', $prompt);
            $this->assertStringContainsString('https://consulting.fobs.dev/en/work/', $prompt); // for leads writing in English
            $this->assertStringContainsString('Let me check.', $prompt);
            $this->assertStringContainsString('assistant virtuel de Boreil', $prompt);
        }
        $this->assertStringContainsString('Tu lui as écrit en premier', $coldPrompt = Assistant::prompt($cold));
        $this->assertStringContainsString('arguments de son secteur', $coldPrompt);
        $this->assertStringContainsString('cliqué sur ta publicité', Assistant::prompt($ad));
    }
}
