<?php

namespace App\Services;

use App\Jobs\SendProspectionMessage;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Writing to leads on WhatsApp, merged from the old prospection app (/var/www/whatsauto):
 * a message per sector the owner can edit, an optional AI draft per lead, sends spaced out so WhatsApp
 * does not flag the number, and replies that land in the lead's journal.
 */
class Prospection
{
    /** The first message for each sector until the owner edits it; {entreprise} becomes the lead's name. */
    public const DEFAULTS = [
        'restaurant' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites de restaurant avec le menu en ligne et les commandes sur WhatsApp, pour que les clients vous trouvent sur Google. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'cafe' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites de café avec la carte, les horaires, le plan d’accès et les commandes sur WhatsApp. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'hotel' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites d’hôtel avec les chambres et la réservation en direct, sans commission des plateformes. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'bar' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites de bar et lounge avec la carte, les soirées à venir et la réservation de table. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'spa' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites de spa avec les soins, les prix et la prise de rendez-vous en ligne. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'retail' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des boutiques en ligne avec votre catalogue et la commande sur WhatsApp, pour vendre même boutique fermée. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'salon' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites de salon avec les prestations, les prix, vos photos et la prise de rendez-vous en ligne. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'photo' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des portfolios de photographe avec des galeries privées pour livrer les photos à vos clients. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'service' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites qui présentent vos services et vous amènent des demandes de clients depuis Google. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
        'other' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites qui présentent votre activité et vous amènent des clients depuis Google. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?',
    ];

    /** A batch sends at most this many; WhatsApp blocks numbers that write to many strangers at once. */
    public const BATCH = 30;

    public static function template(?string $category): string
    {
        $category = array_key_exists((string) $category, self::DEFAULTS) ? $category : 'other';

        return Setting::get("whatsapp_template.$category") ?? self::DEFAULTS[$category];
    }

    /** Saves a sector's message; the default comes back when it is emptied. */
    public static function saveTemplate(string $category, ?string $text): void
    {
        $text = trim((string) $text);
        Setting::put("whatsapp_template.$category", $text === '' || $text === self::DEFAULTS[$category] ? null : $text);
    }

    public static function draft(Lead $lead): string
    {
        return self::fill(self::template($lead->category), $lead);
    }

    public static function fill(string $text, Lead $lead): string
    {
        return trim(str_replace('{entreprise}', $lead->company_name, $text));
    }

    public static function aiAvailable(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /** A short, direct message written by the AI for this lead, from its sector, description and site. */
    public static function aiDraft(Lead $lead): string
    {
        $category = Lead::getCategories()[$lead->category] ?? $lead->category;
        $prompt = "Tu es Boreil, développeur web au Cameroun. Écris le premier message WhatsApp à une entreprise qui ne te connaît pas. Va droit au but : elle doit comprendre en cinq secondes ce que tu proposes et pouvoir répondre oui.\n\n"
            ."ENTREPRISE\n- Nom : {$lead->company_name}\n- Secteur : {$category}\n- Ce qu’on sait : ".($lead->description ?: 'rien de plus')."\n"
            .($lead->website_url ? "- Site actuel : {$lead->website_url}\n" : "- Pas de site connu\n")
            ."\nLE MESSAGE, 40 mots au plus, dans cet ordre\n"
            ."1. « Bonjour {$lead->company_name}, je suis Boreil, développeur web. »\n"
            ."2. Une phrase : le site que tu fais pour ce type d’entreprise et ce qu’il lui apporte concrètement (clients trouvés sur Google, réservations, commandes, rendez-vous). Choisis l’apport d’après ce qu’on sait d’elle. S’il y a déjà un site, propose de le refaire, sans le critiquer.\n"
            ."3. « Mes réalisations : consulting.fobs.dev/realisations. »\n"
            ."4. Une seule question fermée qui demande la suite, comme « Je vous envoie une proposition ? »\n"
            ."\nÀ ÉVITER\n- Compliments, « j’espère que vous allez bien », « je me permets », « n’hésitez pas » et toute phrase de politesse ou de remplissage\n"
            ."- Questions sur leurs besoins en général, listes, plus d’une question\n"
            ."- Émojis, points d’exclamation, argot\n"
            ."- Chiffres, prix, clients ou résultats inventés\n"
            ."\nEXEMPLE, pour un spa\nBonjour Spa Lotus, je suis Boreil, développeur web. Je crée des sites de spa avec les soins, les prix et la prise de rendez-vous en ligne. Mes réalisations : consulting.fobs.dev/realisations. Je vous envoie une proposition ?\n"
            ."\nRéponds seulement avec le message.";
        return trim(self::gemini($prompt), " \n\"«»");
    }

    /** The message a queued send uses: the given text, the AI's, or the sector's (also when the AI fails). */
    public static function compose(Lead $lead, ?string $text, bool $ai): string
    {
        if ($text !== null) {
            return self::fill($text, $lead);
        }
        if ($ai && self::aiAvailable()) {
            try {
                return self::aiDraft($lead);
            } catch (RuntimeException) {
            }
        }

        return self::draft($lead);
    }

    /** Sends now, writes it in the lead's journal with the next follow-up, and moves the lead to "Message envoyé". */
    public static function send(Lead $lead, string $text, ?string $followUp = null): void
    {
        WhatsApp::send($lead->contact_phone, $text);
        Activity::record($lead, 'whatsapp', 'Envoyé : '.$text, today()->toDateString(), $followUp ?? today()->addDays(3)->toDateString());
        $lead->advanceTo(Lead::STATUS_EMAIL_SENT);
    }

    /**
     * Queues one message per lead, 40 to 90 seconds apart, after anything already queued.
     * $text null means each lead's sector message, or the AI's when $ai. Returns when the last one leaves.
     */
    public static function queue(iterable $leads, ?string $text = null, bool $ai = false): Carbon
    {
        $slot = Setting::get('whatsapp_next_slot');
        $at = $slot && Carbon::parse($slot)->isFuture() ? Carbon::parse($slot) : now();
        $last = $at;
        foreach ($leads as $lead) {
            SendProspectionMessage::dispatch($lead->id, $text, $ai)->delay($at);
            $last = $at;
            $at = $at->copy()->addSeconds(random_int(40, 90));
        }
        Setting::put('whatsapp_next_slot', $at->toIso8601String());

        return $last;
    }

    /** Messages waiting in the queue, and when the last one leaves. */
    public static function pending(): array
    {
        $jobs = DB::table('jobs')->where('payload', 'like', '%SendProspectionMessage%');

        return ['count' => $jobs->count(), 'until' => ($t = $jobs->max('available_at')) ? Carbon::createFromTimestamp($t)->timezone(config('app.timezone')) : null];
    }

    /** Where a Click-to-WhatsApp ad contact's first message says it comes from. */
    public const FROM_AD = 'Arrivé par la publicité Facebook';

    public const FROM_CHAT = 'A écrit de lui-même sur WhatsApp';

    public const FROM_KNOWN = 'Vous avait déjà écrit sur WhatsApp';

    /** The label each new contact gets, after where they come from: it sorts the leads list. */
    public const SOURCES = ['ad' => 'Publicité Facebook', 'chat' => 'Contact WhatsApp', 'known' => 'Déjà en contact'];

    /**
     * A message that reached the linked phone (Evolution "messages.upsert" data). When it comes from a lead, it goes in
     * the lead's journal, the lead moves to "Réponse reçue" and shows in today's list. The first message of someone who
     * tapped the Facebook ad makes them a lead. Anything else is ignored, never stored.
     * Returns ['lead', 'text', 'activity', 'new' => true for a lead just made from the ad] or null.
     */
    public static function incoming(array $data): ?array
    {
        if (($data['key']['fromMe'] ?? true) !== false) {
            return null;
        }
        $phone = self::phone($data);
        $lead = $phone ? Lead::whereNotNull('contact_phone')->get()->first(fn (Lead $l) => WhatsApp::samePhone($l->contact_phone, $phone)) : null;
        $text = self::text($data);
        // anyone new who writes on their own becomes a lead; where they come from only sorts them
        // shortcut: a private id without its phone number (Evolution gave none before 2026-12-21) is skipped, resolve the id if it comes back
        $new = null;
        if ($phone && ! $lead && $text !== null && self::individual($data)) {
            $ad = self::adTitle($data);
            [$new, $origin, $answer] = match (true) {
                $ad !== null => ['ad', self::FROM_AD.($ad !== '' ? ' « '.$ad.' »' : '').'.', Assistant::forAds()],
                WhatsApp::wroteTo(self::jids($data)) => ['known', self::FROM_KNOWN.self::via($data).'.', Assistant::forOthers()],
                default => ['chat', self::FROM_CHAT.self::via($data).'.', Assistant::forOthers()],
            };
        }
        if ($new) {
            $name = trim((string) ($data['pushName'] ?? ''));
            $lead = Lead::create([
                'company_name' => $name !== '' ? $name : 'Contact '.WhatsApp::pretty($phone),
                'contact_person' => $name !== '' ? $name : null,
                'contact_phone' => WhatsApp::pretty($phone),
                'category' => 'other',
                'description' => $origin,
                'status' => Lead::STATUS_NOT_TOUCHED,
                'priority' => Lead::PRIORITY_HIGH,
                'assistant' => $answer && Assistant::allowed($phone),
                'tags' => [self::SOURCES[$new]],
            ]);
        } elseif ($lead && ! $lead->assistant && $text !== null && Assistant::allowed($lead->contact_phone)
            && $lead->activities()->where('body', 'like', 'Assistant en pause : %')->doesntExist()) {
            $lead->update(['assistant' => true]); // never stopped by the owner (an older lead): it answers them too
        }
        if (! $lead || $text === null) {
            return null; // not a lead; or a reaction, an edit, a read receipt
        }
        $body = 'Reçu : '.$text;
        $at = isset($data['messageTimestamp']) ? Carbon::createFromTimestamp((int) $data['messageTimestamp'])->timezone(config('app.timezone')) : now();
        if ($lead->activities()->where('body', $body)->where('happened_at', '>=', $at->copy()->subMinutes(2))->exists()) {
            return null; // the same message delivered twice
        }

        $activity = $lead->activities()->create(['type' => 'whatsapp', 'body' => $body, 'happened_at' => $at]);
        $lid = collect(self::jids($data))->first(fn ($j) => str_ends_with($j, '@lid'));
        if ($lid) { // where "typing…" shows for them
            Cache::forever("whatsapp.lid.{$lead->id}", $lid);
        }
        if (isset($data['key']['id'])) { // read (blue ticks) when the assistant answers
            $unread = [...Cache::get("whatsapp.unread.{$lead->id}", []), ['remoteJid' => "$phone@s.whatsapp.net", 'fromMe' => false, 'id' => $data['key']['id']]];
            Cache::put("whatsapp.unread.{$lead->id}", array_slice($unread, -20), now()->addWeek());
        }
        $lead->advanceTo(Lead::STATUS_RESPONSE_RECEIVED);
        $lead->update(['last_contact_date' => $at, 'next_follow_up_date' => today()]);

        return ['lead' => $lead, 'text' => $text, 'activity' => $activity, 'new' => $new];
    }

    /** A one-to-one chat, not a group, a channel or a status. */
    public static function individual(array $data): bool
    {
        return (bool) preg_match('/@(s\.whatsapp\.net|lid)$/', (string) ($data['key']['remoteJid'] ?? ''));
    }

    /** The chat's addresses as WhatsApp gave them (a phone address and/or a private id). */
    public static function jids(array $data): array
    {
        return array_values(array_filter([$data['key']['remoteJid'] ?? null, $data['key']['remoteJidAlt'] ?? null], 'is_string'));
    }

    /** The other side's number (digits) in a webhook message, whether WhatsApp gave a phone address or a private id. */
    public static function phone(array $data): ?string
    {
        $key = $data['key'] ?? [];
        $jid = collect([$key['remoteJid'] ?? null, $key['remoteJidAlt'] ?? null, $key['senderPn'] ?? null])
            ->first(fn ($j) => is_string($j) && str_ends_with($j, '@s.whatsapp.net'));

        return $jid ? strstr($jid, '@', true) : null;
    }

    /** A webhook message as text; what cannot be read becomes [message vocal], [photo]…; null for reactions and receipts. */
    public static function text(array $data): ?string
    {
        $m = $data['message'] ?? [];
        while (is_array($inner = $m['ephemeralMessage']['message'] ?? $m['viewOnceMessage']['message'] ?? $m['viewOnceMessageV2']['message'] ?? $m['documentWithCaptionMessage']['message'] ?? null)) {
            $m = $inner; // disappearing, view-once and captioned documents wrap the real message
        }
        $text = $m['conversation'] ?? $m['extendedTextMessage']['text'] ?? $m['imageMessage']['caption'] ?? $m['videoMessage']['caption'] ?? $m['documentMessage']['caption']
            ?? $m['buttonsResponseMessage']['selectedDisplayText'] ?? $m['templateButtonReplyMessage']['selectedDisplayText'] ?? $m['listResponseMessage']['title']
            ?? $m['interactiveResponseMessage']['body']['text'] ?? null;

        return $text ?? match (true) {
            isset($m['audioMessage']) => '[message vocal]', isset($m['imageMessage']) => '[photo]', isset($m['videoMessage']) || isset($m['ptvMessage']) => '[vidéo]',
            isset($m['documentMessage']) => '[document]', isset($m['stickerMessage']) => '[autocollant]',
            isset($m['contactMessage']) || isset($m['contactsArrayMessage']) => '[contact]', isset($m['locationMessage']) || isset($m['liveLocationMessage']) => '[position]',
            // anything else a person sent still counts; only reactions, edits, deletions and receipts are not messages
            (bool) array_diff(array_keys($m), ['reactionMessage', 'encReactionMessage', 'protocolMessage', 'editedMessage', 'pollUpdateMessage', 'senderKeyDistributionMessage', 'messageContextInfo', 'keepInChatMessage', 'pinInChatMessage']) => '[message]',
            default => null,
        };
    }

    /** The ad's title when the message was sent from a Click-to-WhatsApp ad ('' when it has none), else null. */
    public static function adTitle(array $data): ?string
    {
        foreach (self::contexts($data) as $c) {
            if (($c['conversionSource'] ?? null) === 'FB_Ads' || ($c['externalAdReply']['sourceType'] ?? null) === 'ad') {
                return trim((string) ($c['externalAdReply']['title'] ?? ''));
            }
        }

        return null;
    }

    /** How a direct contact opened the chat, as WhatsApp tells it, in words for the lead's description. */
    private static function via(array $data): string
    {
        foreach (self::contexts($data) as $c) {
            $how = match ($c['entryPointConversionSource'] ?? null) {
                'click_to_chat_link' => 'un lien WhatsApp, comme le bouton du site',
                'phone_number_hyperlink' => 'votre numéro, touché sur une page',
                'global_search_new_chat' => 'votre numéro, cherché dans WhatsApp',
                default => null,
            };
            if ($how) {
                return " (par $how)";
            }
        }

        return '';
    }

    /** The message's context blocks: Evolution's own and those inside the message parts. */
    private static function contexts(array $data): array
    {
        return array_values(array_filter(array_merge([$data['contextInfo'] ?? null], array_map(fn ($part) => is_array($part) ? ($part['contextInfo'] ?? null) : null, (array) ($data['message'] ?? []))), 'is_array'));
    }

    /** Asks Gemini; with $schema the answer is JSON in that shape. Throws a RuntimeException in French when it fails. */
    public static function gemini(string $prompt, ?array $schema = null): string
    {
        $config = ['temperature' => $schema ? 0.3 : 0.5, 'maxOutputTokens' => $schema ? 2048 : 1024] + ($schema ? ['responseMimeType' => 'application/json', 'responseSchema' => $schema] : []);
        $res = Http::timeout(30)->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => $config,
            ]);
        $text = trim((string) $res->json('candidates.0.content.parts.0.text'));
        if (! $res->successful() || $text === '') {
            throw new RuntimeException('L’IA n’a pas pu écrire le message ('.($res->json('error.message') ?? $res->status()).').');
        }

        return $text;
    }
}
