<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The owner's WhatsApp line, through the Evolution API that runs on the same server (/var/www/evolution-api).
 * One instance (config services.evolution.instance), linked to the phone with a QR code or a pairing code.
 * Its webhook posts incoming messages to /api/whatsapp/{token} (WhatsAppController::webhook).
 */
class WhatsApp
{
    public static function configured(): bool
    {
        return filled(config('services.evolution.url')) && filled(config('services.evolution.key'));
    }

    /** The secret part of the webhook address, so nobody else can post fake replies. */
    public static function webhookToken(): string
    {
        return substr(hash_hmac('sha256', 'whatsapp-webhook', (string) config('app.key')), 0, 40);
    }

    /**
     * ['state' => open|connecting|close|missing|error, 'number' => linked number, 'name' => WhatsApp name, 'error' => why].
     * Cached a few seconds: every admin page asks for it. The state is a light call; which phone is linked is the
     * heavier one (0.2 to 0.4 s), so it is kept until the phone is unlinked, or for 10 minutes.
     */
    public static function status(bool $fresh = false): array
    {
        if (! self::configured()) {
            return ['state' => 'error', 'error' => 'L’API WhatsApp n’est pas configurée (EVOLUTION_API_URL et EVOLUTION_API_KEY).'];
        }
        if ($fresh) {
            Cache::forget('whatsapp.status');
        }

        return Cache::remember('whatsapp.status', 15, function () {
            try {
                $res = self::api(5)->get('/instance/connectionState/'.self::instance());
            } catch (ConnectionException) {
                return ['state' => 'error', 'error' => 'Le serveur WhatsApp (Evolution API) ne répond pas : rien ne peut partir pour l’instant. Réessayez dans quelques minutes.'];
            }
            if ($res->status() === 404) {
                return ['state' => 'missing'];
            }
            if (! $res->successful()) {
                return ['state' => 'error', 'error' => self::reason($res)];
            }
            $state = $res->json('instance.state') ?? 'close';
            if ($state !== 'open') {
                Cache::forget('whatsapp.linked'); // the next link may be another phone

                return ['state' => $state];
            }
            $linked = Cache::get('whatsapp.linked');
            if (! $linked) {
                $i = rescue(fn () => self::api(5)->get('/instance/fetchInstances', ['instanceName' => self::instance()])->json('0'), null, false) ?? [];
                $linked = ['number' => strstr((string) ($i['ownerJid'] ?? ''), '@', true) ?: null, 'name' => $i['profileName'] ?? null];
                if ($linked['number']) {
                    Cache::put('whatsapp.linked', $linked, 600);
                }
            }

            return ['state' => $state] + $linked;
        });
    }

    /**
     * Starts linking the phone: ['qr' => PNG data URL to scan] or, given a number, ['code' => 8 characters to type in WhatsApp].
     * Creates the instance the first time and points its webhook here.
     */
    public static function link(?string $number = null): array
    {
        $number = $number ? self::number($number) : null;
        $webhook = ['enabled' => true, 'url' => route('whatsapp.webhook', self::webhookToken()), 'byEvents' => false, 'base64' => false, 'events' => ['MESSAGES_UPSERT']];

        if (self::status(true)['state'] === 'missing') {
            $res = self::api()->post('/instance/create', array_filter(['instanceName' => self::instance(), 'integration' => 'WHATSAPP-BAILEYS', 'qrcode' => true, 'number' => $number, 'webhook' => $webhook]));
            $qr = $res->json('qrcode') ?? [];
        } else {
            self::api()->post('/webhook/set/'.self::instance(), ['webhook' => $webhook]);
            $res = self::api()->get('/instance/connect/'.self::instance(), array_filter(['number' => $number]));
            $qr = $res->json() ?? [];
        }
        Cache::forget('whatsapp.status');
        Cache::forget('whatsapp.linked');
        if (! $res->successful()) {
            throw new RuntimeException(self::reason($res));
        }

        return $number && ! empty($qr['pairingCode']) ? ['code' => $qr['pairingCode']] : array_filter(['qr' => $qr['base64'] ?? null]);
    }

    public static function unlink(): void
    {
        self::api()->delete('/instance/logout/'.self::instance());
        Cache::forget('whatsapp.status');
        Cache::forget('whatsapp.linked');
    }

    /**
     * Shows the linked number online or offline. Offline, WhatsApp shows senders a single grey tick, even once
     * the assistant has answered; online, their messages arrive with two.
     */
    public static function presence(bool $online): bool
    {
        return self::configured() && (bool) rescue(fn () => self::api(5)->post('/instance/setPresence/'.self::instance(), ['presence' => $online ? 'available' : 'unavailable'])->successful(), false, false);
    }

    /** Marks received messages read (blue ticks). Keys: remoteJid (a phone address: Evolution skips private ids), fromMe, id. */
    public static function read(array $keys): void
    {
        if ($keys && self::configured()) {
            rescue(fn () => self::api(5)->post('/chat/markMessageAsRead/'.self::instance(), ['readMessages' => array_values($keys)]), null, false);
        }
    }

    /** Whether the linked number has ever written in this chat. When WhatsApp cannot tell, it answers yes: better quiet than wrong. */
    public static function wroteTo(array $jids): bool
    {
        foreach ($jids as $jid) {
            $res = rescue(fn () => self::api(10)->post('/chat/findMessages/'.self::instance(), ['where' => ['key' => ['remoteJid' => $jid, 'fromMe' => true]], 'limit' => 1]), null, false);
            $total = $res?->successful() ? $res->json('messages.total') : null;
            if (! is_int($total) || $total > 0) {
                return true;
            }
        }

        return false;
    }

    /** Words every "no account" error contains, so the pages can pick those out. */
    public const NO_ACCOUNT = 'n’a pas de compte WhatsApp';

    /**
     * Digits WhatsApp understands, with the country code, however the number was written: spaces, dots, dashes, +237,
     * 00237, 9 digits without 237, an old 8-digit Cameroon number, or two numbers in one field (the first valid one).
     * Null when nothing in it can be a phone number.
     */
    public static function number(?string $phone): ?string
    {
        foreach (preg_split('~\s*(?:/|,|;|\||\sou\s|\sor\s)\s*~iu', (string) $phone) as $part) {
            $d = preg_replace('/^00/', '', preg_replace('/\D/', '', $part));
            if (strlen($d) === 9 && in_array($d[0], ['6', '2'], true)) {
                $d = '237'.$d;
            } elseif (strlen($d) === 8) {
                $d = '237'.$d; // written before 2014; candidates() also tries it with the 6
            }
            if (strlen($d) >= 10 && strlen($d) <= 15) {
                return $d;
            }
        }

        return null;
    }

    /**
     * The forms of a number to try, best first. Cameroon went from 8 to 9 digits (a leading 6) in 2014 and
     * some accounts still answer on the old form, so a Cameroon mobile is tried with and without that 6.
     */
    public static function candidates(string $number): array
    {
        return match (true) {
            (bool) preg_match('/^2376(\d{8})$/', $number, $m) => [$number, '237'.$m[1]],
            (bool) preg_match('/^237(\d{8})$/', $number, $m) => ['2376'.$m[1], $number],
            default => [$number],
        };
    }

    /** +237 672 09 70 25, for messages. */
    public static function pretty(string $digits): string
    {
        return match (true) {
            (bool) preg_match('/^237(\d{3})(\d{2})(\d{2})(\d{2})$/', $digits, $m) => "+237 $m[1] $m[2] $m[3] $m[4]",
            (bool) preg_match('/^237(\d{2})(\d{2})(\d{2})(\d{2})$/', $digits, $m) => "+237 $m[1] $m[2] $m[3] $m[4]",
            default => '+'.$digits,
        };
    }

    /** "Le numéro … n’a pas de compte WhatsApp (essayé aussi …)", naming every form tried. */
    public static function noAccountMessage(string $number): string
    {
        $tried = array_map(self::pretty(...), self::candidates($number));

        return 'Le numéro '.$tried[0].' '.self::NO_ACCOUNT.(isset($tried[1]) ? ' (essayé aussi à l’ancien format, sans le 6 : '.$tried[1].')' : '').'. Vérifiez-le sur la fiche du prospect.';
    }

    /** Those of these numbers (digits) with no WhatsApp account in any form; empty when the check itself fails, the send will tell. */
    public static function withoutAccount(array $numbers): array
    {
        try {
            $res = self::api(30)->post('/chat/whatsappNumbers/'.self::instance(), ['numbers' => array_values(array_unique(array_merge(...array_map(self::candidates(...), $numbers))))]);
        } catch (ConnectionException) {
            return [];
        }
        if (! $res->successful() || ! is_array($res->json())) {
            return [];
        }
        $on = collect($res->json())->where('exists', true)->flatMap(fn ($r) => [(string) ($r['number'] ?? ''), strtok((string) ($r['jid'] ?? ''), '@')])->all();

        return array_values(array_filter($numbers, fn ($n) => ! array_intersect(self::candidates($n), $on)));
    }

    /**
     * Sends now, after showing "typing…" for $typing milliseconds, and returns the message's WhatsApp id.
     * Every failure is a RuntimeException whose message says what happened and what to do.
     */
    /** $chat: the address the person writes from, when it is a private id (…@lid): "typing…" only shows there. */
    public static function send(?string $phone, string $text, int $typing = 1200, ?string $chat = null): ?string
    {
        if (blank($phone)) {
            throw new RuntimeException('Ce prospect n’a pas de numéro de téléphone : ajoutez-le sur sa fiche.');
        }
        $number = self::number($phone) ?? throw new RuntimeException("« {$phone} » n’est pas un numéro de téléphone : corrigez-le sur la fiche du prospect.");
        $status = self::status();
        if ($status['state'] === 'error') {
            throw new RuntimeException($status['error']);
        }
        if ($status['state'] !== 'open') {
            throw new RuntimeException('Le téléphone n’est pas relié à fobs.dev : reliez-le sur la page Prospection WhatsApp, puis renvoyez.');
        }
        $typed = $chat && $typing > 0 && rescue(fn () => self::api(20)->post('/chat/sendPresence/'.self::instance(), ['number' => $chat, 'presence' => 'composing', 'delay' => $typing])->successful(), false, false);
        foreach (self::candidates($number) as $try) {
            try {
                $res = self::api(40)->post('/message/sendText/'.self::instance(), ['number' => $try, 'text' => $text, 'delay' => $typed ? 0 : $typing]);
            } catch (ConnectionException) {
                throw new RuntimeException('L’API WhatsApp n’a pas répondu en 40 secondes. Le message est peut-être parti : regardez dans WhatsApp avant de le renvoyer.');
            }
            if ($res->successful()) {
                $id = $res->json('key.id');
                if ($id) {
                    Cache::put("whatsapp.sent.$id", true, now()->addDay()); // so its echo is not taken for one typed on the phone
                }

                return $id;
            }
            if (! str_contains($res->body(), '"exists":false')) {
                throw new RuntimeException(self::reason($res));
            }
        }
        throw new RuntimeException(self::noAccountMessage($number));
    }

    /** Whether this message id left from fobs.dev rather than from the phone itself. */
    public static function sentHere(string $id): bool
    {
        return Cache::has("whatsapp.sent.$id");
    }

    /** The same person whatever the format: the last nine digits. */
    public static function samePhone(?string $a, ?string $b): bool
    {
        $last = fn ($p) => substr(preg_replace('/\D/', '', (string) $p), -9);

        return strlen($last($a)) === 9 && $last($a) === $last($b);
    }

    private static function instance(): string
    {
        return config('services.evolution.instance');
    }

    private static function api(int $timeout = 20): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.evolution.url'), '/'))
            ->withHeaders(['apikey' => config('services.evolution.key')])->acceptJson()->timeout($timeout);
    }

    private static function reason(Response $res): string
    {
        $message = collect((array) ($res->json('response.message') ?? $res->json('message') ?? []))->flatten()->filter(fn ($m) => is_string($m))->implode(' ');

        return match (true) {
            in_array($res->status(), [401, 403]) => 'Le serveur WhatsApp refuse la clé de fobs.dev (EVOLUTION_API_KEY dans le .env).',
            str_contains($message, 'Connection Closed') => 'Le téléphone s’est déconnecté de fobs.dev : reliez-le à nouveau sur la page Prospection WhatsApp, puis renvoyez.',
            default => 'WhatsApp a refusé le message (erreur '.$res->status().' de l’API'.($message ? ' : '.$message : '').').',
        };
    }
}
