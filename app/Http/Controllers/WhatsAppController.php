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
            'recent' => Activity::where('type', 'whatsapp')->where('subject_type', 'lead')->with('subject')->latest('happened_at')->take(12)->get(),
            'pending' => Prospection::pending(),
            'categories' => Lead::getCategories(),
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
            return back()->withErrors(['lead_ids' => 'Reliez d’abord le téléphone.']);
        }

        $leads = Lead::whereIn('id', $data['lead_ids'])->get();
        $last = Prospection::queue($leads, null, $data['mode'] === 'ia');

        return back()->with('success', trans_choice('{1} 1 message programmé, il part vers :time.|[2,*] :count messages programmés, un toutes les minutes environ ; le dernier part vers :time.', $leads->count(), ['time' => $last->format('H:i')]));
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
