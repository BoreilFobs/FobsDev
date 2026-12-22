<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\FirebaseService;
use App\Services\Assistant;
use App\Services\Prospection;
use App\Services\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/** The "Prospection WhatsApp" page, sending from a lead's page, and the webhook the Evolution API posts replies to. */
class WhatsAppController extends Controller
{
    /** Leads that can be written to: a phone number, not contacted yet. */
    private const TO_CONTACT = [Lead::STATUS_NOT_TOUCHED, Lead::STATUS_ANALYZED];

    /** How the queue writes a send that failed in the lead's journal. */
    public const FAILED = 'Message WhatsApp non envoyé : ';

    public function index(Request $request)
    {
        $status = WhatsApp::status(true);
        $link = null;
        if ($request->boolean('lier') && $status['state'] !== 'open' && WhatsApp::configured()) {
            try {
                $link = WhatsApp::link($request->query('numero'));
            } catch (Throwable $e) {
                $link = ['error' => $e->getMessage()];
            }
        }

        $toContact = Lead::whereNotNull('contact_phone')->where('contact_phone', '!=', '')->whereIn('status', self::TO_CONTACT)
            ->when($request->filled('categorie'), fn ($q) => $q->where('category', $request->query('categorie')))
            ->orderByRaw("priority = 'high' desc")->latest()->get()
            ->filter(fn (Lead $l) => WhatsApp::number($l->contact_phone));

        return view('dashboard.whatsapp.index', [
            'status' => $status,
            'link' => $link,
            'toContact' => $toContact,
            'recent' => self::exchanges()->with('subject')->latest('happened_at')->latest('id')->take(12)->get(),
            // a failed check stays shown until the lead is edited (its number corrected, say)
            'noAccount' => Activity::where('subject_type', 'lead')->whereIn('subject_id', $toContact->pluck('id'))->where('type', 'note')
                ->where('body', 'like', self::FAILED.'%'.WhatsApp::NO_ACCOUNT.'%')->get()
                ->filter(fn (Activity $a) => $a->created_at >= $toContact->firstWhere('id', $a->subject_id)->updated_at)->pluck('subject_id')->unique()->all(),
            'pending' => Prospection::pending(),
            'categories' => Lead::getCategories(),
            'waiting' => Lead::whereNotNull('assistant_question')->latest('assistant_asked_at')->get(),
        ]);
    }

    /** Sent messages, replies and failed sends, on leads. */
    public static function exchanges()
    {
        return Activity::where('subject_type', 'lead')
            ->where(fn ($q) => $q->where('type', 'whatsapp')->orWhere(fn ($q) => $q->where('type', 'note')->where('body', 'like', self::FAILED.'%')));
    }

    /**
     * Polled by the admin while messages are queued (and always on the WhatsApp page): what happened since
     * the exchange `apres`, so each send, failure and reply shows the moment it happens.
     */
    public function live(Request $request)
    {
        $events = self::exchanges()->where('id', '>', (int) $request->query('apres'))->with('subject')->oldest('id')->take(30)->get();
        $pending = Prospection::pending();

        return response()->json([
            'state' => WhatsApp::status()['state'],
            'pending' => ['count' => $pending['count'], 'until' => $pending['until']?->format('H:i')],
            'events' => $events->map(fn (Activity $a) => [
                'id' => $a->id,
                'kind' => $a->type === 'note' ? 'failed' : (str_starts_with($a->body, 'Reçu : ') ? 'received' : 'sent'),
                'lead' => $a->subject?->company_name ?? 'Prospect supprimé',
                'lead_id' => $a->subject_id,
                'text' => Str::limit(Str::after($a->body, ' : '), 300),
            ]),
            'last' => max((int) $request->query('apres'), (int) $events->max('id')),
        ]);
    }

    /** Polled while the QR code is on screen. */
    public function state()
    {
        return response()->json(['state' => WhatsApp::status(true)['state']]);
    }

    public function unlink()
    {
        WhatsApp::unlink();

        return redirect()->route('dashboard.whatsapp')->with('success', 'Le téléphone n’est plus relié.');
    }

    public function template(Request $request, string $category)
    {
        abort_unless(array_key_exists($category, Prospection::DEFAULTS), 404);
        Prospection::saveTemplate($category, $request->validate(['text' => 'nullable|string|max:2000'])['text'] ?? null);

        return back()->with('success', 'Message « '.Lead::getCategories()[$category].' » enregistré.');
    }

    /** The "Assistant" card: on or off, the owner's personal number, the gentle first message. */
    /** Notes the conversation page shows between the messages: what the assistant asked, was told, did. */
    public const THREAD_NOTES = ['Question à Boreil : ', 'Réponse de Boreil : ', 'Assistant en pause : ', 'Étiquettes ajoutées par l’assistant : ', self::FAILED];

    /**
     * Every WhatsApp conversation, latest first, with who answers it: the assistant, the owner, or the assistant
     * waiting on the owner; and one conversation's thread (?lead=ID, else the latest on a wide screen).
     */
    public function conversations(Request $request)
    {
        $all = Lead::inConversation()->take(300)->get();
        $state = fn (Lead $l) => $l->assistant_question ? 'attente' : ($l->assistant ? 'ia' : 'vous');
        $counts = $all->countBy($state);
        $filter = in_array($request->query('filtre'), ['ia', 'attente', 'vous'], true) ? $request->query('filtre') : null;
        $leads = $filter ? $all->filter(fn (Lead $l) => $state($l) === $filter)->values() : $all;
        // shortcut: reads every message of the listed leads to keep each one's latest; a window query if that reaches tens of thousands
        $lastMessages = Activity::where('subject_type', 'lead')->where('type', 'whatsapp')->whereIn('subject_id', $leads->pluck('id'))->orderBy('happened_at')->orderBy('id')->get(['id', 'subject_id', 'body', 'happened_at'])->keyBy('subject_id');
        $current = $request->filled('lead') ? Lead::find($request->query('lead')) : $leads->first();
        $thread = $current ? $current->activities()->where(fn ($q) => $q->where('type', 'whatsapp')
            ->orWhere(fn ($q) => $q->where('type', 'note')->where(fn ($q) => collect(self::THREAD_NOTES)->each(fn ($n) => $q->orWhere('body', 'like', $n.'%')))))
            ->reorder('happened_at')->orderBy('id')->get() : collect(); // the relation lists latest first

        return view('dashboard.whatsapp.conversations', compact('leads', 'lastMessages', 'current', 'thread', 'counts', 'filter', 'state') + ['total' => $all->count()]);
    }

    /** The assistant's page: its settings, the questions waiting on the owner, the conversations it carries. */
    public function assistantPage()
    {
        return view('dashboard.whatsapp.assistant', [
            'waiting' => Lead::whereNotNull('assistant_question')->latest('assistant_asked_at')->get(),
            'answering' => Lead::where('assistant', true)->latest('updated_at')->get(), // a question waiting on the owner does not stop it
        ]);
    }

    public function assistant(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'boolean',
            'ads' => 'boolean',
            'others' => 'boolean',
            'followups' => 'boolean',
            'followup_hours' => ['nullable', Rule::in(Assistant::FOLLOW_UP_HOURS)],
            'followup_days' => ['nullable', Rule::in(Assistant::FOLLOW_UP_DAYS)],
            'opens' => 'required|integer|min:0|max:23',
            'closes' => 'required|integer|min:1|max:24|gt:opens',
            'owner_phone' => 'nullable|string|max:30',
            'opener' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:3000',
            'tags' => 'nullable|string|max:2000',
        ], ['closes.gt' => 'L’heure de fin doit venir après l’heure de début.']);
        $owner = filled($data['owner_phone'] ?? null) ? WhatsApp::number($data['owner_phone']) : null;
        if (filled($data['owner_phone'] ?? null) && ! $owner) {
            return back()->withErrors(['owner_phone' => '« '.$data['owner_phone'].' » n’est pas un numéro de téléphone.'])->withInput();
        }
        if ($owner && WhatsApp::samePhone($owner, WhatsApp::status()['number'] ?? null)) {
            return back()->withErrors(['owner_phone' => 'C’est le numéro relié à fobs.dev : donnez votre numéro personnel, celui où l’assistant vous écrit.'])->withInput();
        }
        if ($request->boolean('enabled') && ! $owner) {
            return back()->withErrors(['owner_phone' => 'Donnez votre numéro personnel : l’assistant vous y pose ses questions.'])->withInput();
        }
        $opener = trim((string) ($data['opener'] ?? ''));
        $tags = Assistant::cleanTags(explode("\n", (string) ($data['tags'] ?? '')));
        Setting::put('assistant.enabled', $request->boolean('enabled') ? '1' : null);
        Setting::put('assistant.ads', $request->boolean('ads') ? null : '0');
        Setting::put('assistant.others', $request->boolean('others') ? null : '0');
        Setting::put('assistant.followups', $request->boolean('followups') ? null : '0');
        Setting::put('assistant.followup_hours', in_array((int) ($data['followup_hours'] ?? 4), [0, 4], true) ? null : (string) $data['followup_hours']);
        Setting::put('assistant.followup_days', in_array((int) ($data['followup_days'] ?? 3), [0, 3], true) ? null : (string) $data['followup_days']);
        Setting::put('assistant.opens', $data['opens'] == Assistant::OPENS ? null : (string) $data['opens']);
        Setting::put('assistant.closes', $data['closes'] == Assistant::CLOSES ? null : (string) $data['closes']);
        Setting::put('assistant.owner_phone', $owner);
        Setting::put('assistant.opener', $opener === '' || $opener === Assistant::OPENER ? null : $opener);
        Setting::put('assistant.notes', trim((string) ($data['notes'] ?? '')) ?: null);
        Setting::put('assistant.tags', $tags === Assistant::TAGS ? null : implode("\n", $tags)); // empty: it labels nothing
        Assistant::presence(true);

        return back()->with('success', $request->boolean('enabled') ? 'Assistant activé : il répond '.Assistant::hoursLabel().', heure du Cameroun.' : 'Réglages enregistrés. L’assistant est désactivé : il ne répond à personne.');
    }

    /** "Laisser l'assistant répondre" / "Mettre l'assistant en pause" on a lead's page. */
    public function assistantLead(Request $request, Lead $lead)
    {
        if (! $request->boolean('on')) {
            Assistant::pause($lead, 'vous l’avez mis en pause.');

            return back()->with('success', 'L’assistant ne répond plus à '.$lead->company_name.'.');
        }
        if (! Assistant::allowed($lead->contact_phone)) {
            return back()->withErrors(['assistant' => 'L’assistant ne parle pas aux numéros européens : là-bas, la loi demande de dire qu’on écrit avec une IA. Répondez vous-même.']);
        }
        $lead->update(['assistant' => true, 'assistant_question' => null, 'assistant_question_id' => null]);
        $last = $lead->activities()->where('type', 'whatsapp')->latest('happened_at')->latest('id')->first();
        if ($last && str_starts_with($last->body, 'Reçu : ')) {
            Assistant::schedule($lead, $last); // the lead is waiting for an answer
        }

        return back()->with('success', 'L’assistant répond à '.$lead->company_name.(Assistant::enabled() ? '.' : ' dès que vous l’activez sur la page Prospection WhatsApp.'));
    }

    /** "Envoyer à la sélection": queues the messages, spaced out. */
    public function batch(Request $request)
    {
        $data = $request->validate([
            'lead_ids' => 'required|array|max:'.Prospection::BATCH,
            'lead_ids.*' => 'integer|exists:leads,id',
            'mode' => ['required', Rule::in(['modele', 'ia', 'conversation'])],
        ], ['lead_ids.required' => 'Cochez au moins un prospect.', 'lead_ids.max' => 'Pas plus de '.Prospection::BATCH.' prospects à la fois : WhatsApp bloque les numéros qui écrivent à trop d’inconnus d’un coup.']);
        if (WhatsApp::status(true)['state'] !== 'open') {
            return back()->withErrors(['lead_ids' => 'Rien n’est programmé : le téléphone n’est pas relié à fobs.dev. Reliez-le dans la carte « Téléphone ».']);
        }

        $conversation = $data['mode'] === 'conversation';
        if ($conversation && ! Assistant::enabled()) {
            return back()->withErrors(['lead_ids' => 'Rien n’est programmé : activez d’abord l’assistant dans la carte « Assistant ».']);
        }

        // checked now, so a number without WhatsApp is said at once instead of failing minutes later
        $leads = Lead::whereIn('id', $data['lead_ids'])->get();
        $european = collect();
        if ($conversation) {
            [$leads, $european] = $leads->partition(fn (Lead $l) => Assistant::allowed($l->contact_phone));
        }
        $missing = WhatsApp::withoutAccount($leads->map(fn (Lead $l) => WhatsApp::number($l->contact_phone))->filter()->values()->all());
        [$none, $leads] = $leads->partition(fn (Lead $l) => in_array(WhatsApp::number($l->contact_phone), $missing, true));
        foreach ($none as $lead) {
            $lead->activities()->create(['type' => 'note', 'body' => self::FAILED.WhatsApp::noAccountMessage(WhatsApp::number($lead->contact_phone)), 'happened_at' => now()]);
        }
        $warning = $none->isEmpty() ? null : 'Pas de compte WhatsApp, rien n’est programmé pour '
            .$none->map(fn (Lead $l) => $l->company_name.' ('.WhatsApp::pretty(WhatsApp::number($l->contact_phone)).')')->implode(', ')
            .($none->count() > 1 ? '. Vérifiez ces numéros sur leur fiche.' : '. Vérifiez ce numéro sur sa fiche.');
        if ($european->isNotEmpty()) {
            $warning = trim($warning.' L’assistant ne parle pas aux numéros européens, rien n’est programmé pour '.$european->pluck('company_name')->implode(', ').' : envoyez-leur le message du secteur.');
        }
        if ($leads->isEmpty()) {
            return back()->withErrors(['lead_ids' => $warning]);
        }
        $since = self::exchanges()->max('id'); // the first message often leaves before the page is back: follow from here
        if ($conversation) {
            Lead::whereIn('id', $leads->pluck('id'))->update(['assistant' => true]);
        }
        $last = Prospection::queue($leads->values(), $conversation ? Assistant::opener() : null, $data['mode'] === 'ia');

        return back()->with('success', trans_choice('{1} 1 message programmé, il part vers :time.|[2,*] :count messages programmés, un toutes les minutes environ ; le dernier part vers :time.', $leads->count(), ['time' => $last->format('H:i')]))
            ->with('error', $warning)->with('wa_since', $since ?? 0);
    }

    /** "Envoyer sur WhatsApp" on a lead's page. */
    public function send(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'wa_text' => 'required|string|max:4000',
            'follow_up_on' => 'nullable|date|after_or_equal:today',
        ], ['wa_text.required' => 'Écrivez le message.']);
        try {
            Prospection::send($lead, $data['wa_text'], $data['follow_up_on'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['wa_text' => $e->getMessage()])->withInput();
        }
        if ($lead->assistant) {
            Assistant::pause($lead, 'vous avez écrit vous-même au prospect.'); // as when the owner writes from the phone
        }

        return back()->with('success', 'Message envoyé sur WhatsApp.');
    }

    /** "Rédiger avec l'IA": the window comes back with the AI's message to read and edit. */
    public function draft(Request $request, Lead $lead)
    {
        try {
            $text = Prospection::aiDraft($lead);
        } catch (RuntimeException $e) {
            return back()->withErrors(['wa_text' => $e->getMessage()])->withInput();
        }

        return back()->withInput(['wa_text' => $text, 'follow_up_on' => $request->input('follow_up_on')]);
    }

    /**
     * Posted by the Evolution API for every message on the phone: the owner's answers to the assistant, messages typed on
     * the phone, and leads' messages (a Facebook ad contact becomes a lead); anything else is ignored.
     */
    public function webhook(Request $request, string $token)
    {
        abort_unless(hash_equals(WhatsApp::webhookToken(), $token), 404);
        $data = (array) $request->input('data');
        $id = $data['key']['id'] ?? null;
        if ($request->input('event') !== 'messages.upsert' || ($id && ! Cache::add("whatsapp.seen.$id", true, now()->addHour()))
            || Assistant::fromPhone($data) || Assistant::fromOwner($data)) {
            return response()->noContent();
        }
        if ($reply = Prospection::incoming($data)) {
            try {
                app(FirebaseService::class)->sendToAllAdmins(
                    match ($reply['new']) {
                        'ad' => 'Nouveau contact de la publicité : '.$reply['lead']->company_name,
                        'chat' => 'Nouveau contact WhatsApp : '.$reply['lead']->company_name,
                        default => $reply['lead']->company_name.' a répondu sur WhatsApp',
                    },
                    Str::limit($reply['text'], 140), ['url' => route('dashboard.leads.show', $reply['lead'])]);
            } catch (Throwable) {
                // no push key on this machine: the reply is in the journal all the same
            }
            Assistant::schedule($reply['lead'], $reply['activity']);
        }

        return response()->noContent();
    }
}
