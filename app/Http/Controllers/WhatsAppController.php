<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Lead;
use App\Services\FirebaseService;
use App\Services\Prospection;
use App\Services\WhatsApp;
use Illuminate\Http\Request;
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

    /** "Envoyer à la sélection": queues the messages, spaced out. */
    public function batch(Request $request)
    {
        $data = $request->validate([
            'lead_ids' => 'required|array|max:'.Prospection::BATCH,
            'lead_ids.*' => 'integer|exists:leads,id',
            'mode' => ['required', Rule::in(['modele', 'ia'])],
        ], ['lead_ids.required' => 'Cochez au moins un prospect.', 'lead_ids.max' => 'Pas plus de '.Prospection::BATCH.' prospects à la fois : WhatsApp bloque les numéros qui écrivent à trop d’inconnus d’un coup.']);
        if (WhatsApp::status(true)['state'] !== 'open') {
            return back()->withErrors(['lead_ids' => 'Rien n’est programmé : le téléphone n’est pas relié à fobs.dev. Reliez-le dans la carte « Téléphone ».']);
        }

        // checked now, so a number without WhatsApp is said at once instead of failing minutes later
        $leads = Lead::whereIn('id', $data['lead_ids'])->get();
        $missing = WhatsApp::withoutAccount($leads->map(fn (Lead $l) => WhatsApp::number($l->contact_phone))->filter()->values()->all());
        [$none, $leads] = $leads->partition(fn (Lead $l) => in_array(WhatsApp::number($l->contact_phone), $missing, true));
        foreach ($none as $lead) {
            $lead->activities()->create(['type' => 'note', 'body' => self::FAILED.WhatsApp::noAccountMessage(WhatsApp::number($lead->contact_phone)), 'happened_at' => now()]);
        }
        $warning = $none->isEmpty() ? null : 'Pas de compte WhatsApp, rien n’est programmé pour '
            .$none->map(fn (Lead $l) => $l->company_name.' ('.WhatsApp::pretty(WhatsApp::number($l->contact_phone)).')')->implode(', ')
            .($none->count() > 1 ? '. Vérifiez ces numéros sur leur fiche.' : '. Vérifiez ce numéro sur sa fiche.');
        if ($leads->isEmpty()) {
            return back()->withErrors(['lead_ids' => $warning]);
        }
        $since = self::exchanges()->max('id'); // the first message often leaves before the page is back: follow from here
        $last = Prospection::queue($leads->values(), null, $data['mode'] === 'ia');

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

    /** Posted by the Evolution API for every message the phone receives; only leads' messages are kept. */
    public function webhook(Request $request, string $token)
    {
        abort_unless(hash_equals(WhatsApp::webhookToken(), $token), 404);
        if ($request->input('event') === 'messages.upsert' && ($reply = Prospection::incoming((array) $request->input('data')))) {
            try {
                app(FirebaseService::class)->sendToAllAdmins($reply['lead']->company_name.' a répondu sur WhatsApp', Str::limit($reply['text'], 140), ['url' => route('dashboard.leads.show', $reply['lead'])]);
            } catch (Throwable) {
                // no push key on this machine: the reply is in the journal all the same
            }
        }

        return response()->noContent();
    }
}
