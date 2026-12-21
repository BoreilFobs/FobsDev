<?php

namespace App\Services;

use App\Jobs\SendProspectionMessage;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Carbon;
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
        'restaurant' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites pour les restaurants : le menu en ligne, les réservations et les commandes sur WhatsApp, pour que les clients vous trouvent facilement sur Google. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'cafe' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites pour les cafés : la carte en ligne, les horaires, la localisation et les commandes sur WhatsApp. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'hotel' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites d’hôtel avec la présentation des chambres et la réservation en direct, pour recevoir plus de réservations sans passer par les commissions des plateformes. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'bar' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites pour les bars et lounges : la carte, les soirées à venir et les réservations de table. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'spa' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites pour les spas avec la liste des soins, les prix et la prise de rendez-vous en ligne. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'retail' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des boutiques en ligne avec le catalogue et la commande sur WhatsApp, pour vendre même quand la boutique est fermée. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'salon' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites pour les salons avec les prestations, les prix, les photos de vos réalisations et la prise de rendez-vous en ligne. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'photo' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des portfolios élégants pour les photographes, avec des galeries privées pour livrer les photos à vos clients. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'service' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites professionnels qui présentent vos services et vous apportent des demandes de clients depuis Google. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
        'other' => 'Bonjour {entreprise}, je suis Boreil, développeur web. Je crée des sites professionnels qui présentent votre activité et vous apportent des clients depuis Google. Vous pouvez voir mes réalisations sur fobs.dev. Est-ce qu’on peut en parler cette semaine ?',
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

    /** A message written by the AI for this lead, from its sector, description and notes (the old app's prompt). */
    public static function aiDraft(Lead $lead): string
    {
        $category = Lead::getCategories()[$lead->category] ?? $lead->category;
        $prompt = "Tu es Boreil, développeur web au Cameroun, et tu écris un premier message WhatsApp à une entreprise que tu prospectes.\n\n"
            ."ENTREPRISE\n- Nom : {$lead->company_name}\n- Secteur : {$category}\n- Ce qu’on sait : ".($lead->description ?: 'rien de plus')."\n"
            .($lead->website_url ? "- Site actuel : {$lead->website_url}\n" : "- Pas de site connu\n")
            ."\nRÈGLES\n- 3 phrases au plus, en français simple et direct, ton détendu mais professionnel\n"
            ."- Dis que tu es développeur web, propose une chose concrète utile à ce secteur, cite le nom de l’entreprise une fois\n"
            ."- Invite à voir tes réalisations sur fobs.dev, termine par une question simple pour en discuter\n"
            ."- Pas d’émoji, pas de formule commerciale, pas d’argot (canon, top, en jette…), n’invente aucun chiffre ni client\n"
            ."\nRéponds seulement avec le message.";
        $res = Http::timeout(30)->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 1024],
            ]);
        $text = trim((string) $res->json('candidates.0.content.parts.0.text'), " \n\"«»");
        if (! $res->successful() || $text === '') {
            throw new RuntimeException('L’IA n’a pas pu écrire le message ('.($res->json('error.message') ?? $res->status()).').');
        }

        return $text;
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

    /**
     * A message that reached the linked phone (Evolution "messages.upsert" data). When it comes from a lead, it goes in
     * the lead's journal, the lead moves to "Réponse reçue" and shows in today's list. Anything else is ignored, never stored.
     */
    public static function incoming(array $data): ?array
    {
        $key = $data['key'] ?? [];
        if (($key['fromMe'] ?? true) !== false) {
            return null;
        }
        $jid = collect([$key['remoteJid'] ?? null, $key['remoteJidAlt'] ?? null, $key['senderPn'] ?? null])
            ->first(fn ($j) => is_string($j) && str_ends_with($j, '@s.whatsapp.net'));
        $lead = $jid ? Lead::whereNotNull('contact_phone')->get()->first(fn (Lead $l) => WhatsApp::samePhone($l->contact_phone, strstr($jid, '@', true))) : null;
        if (! $lead) {
            return null;
        }

        $m = $data['message'] ?? [];
        $text = $m['conversation'] ?? $m['extendedTextMessage']['text'] ?? $m['imageMessage']['caption'] ?? $m['videoMessage']['caption'] ?? null;
        $text ??= match (true) {
            isset($m['audioMessage']) => '[message vocal]', isset($m['imageMessage']) => '[photo]', isset($m['videoMessage']) => '[vidéo]',
            isset($m['documentMessage']) || isset($m['documentWithCaptionMessage']) => '[document]', isset($m['stickerMessage']) => '[autocollant]',
            isset($m['contactMessage']) => '[contact]', isset($m['locationMessage']) => '[position]', default => null,
        };
        if ($text === null) {
            return null; // reactions, edits, read receipts
        }
        $body = 'Reçu : '.$text;
        $at = isset($data['messageTimestamp']) ? Carbon::createFromTimestamp((int) $data['messageTimestamp'])->timezone(config('app.timezone')) : now();
        if ($lead->activities()->where('body', $body)->where('happened_at', '>=', $at->copy()->subMinutes(2))->exists()) {
            return null; // the same message delivered twice
        }

        $lead->activities()->create(['type' => 'whatsapp', 'body' => $body, 'happened_at' => $at]);
        $lead->advanceTo(Lead::STATUS_RESPONSE_RECEIVED);
        $lead->update(['last_contact_date' => $at, 'next_follow_up_date' => today()]);

        return ['lead' => $lead, 'text' => $text];
    }
}
