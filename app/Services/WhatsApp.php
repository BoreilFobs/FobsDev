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
     * Cached a few seconds: the lead page asks for it on every visit.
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
                $res = self::api(5)->get('/instance/fetchInstances', ['instanceName' => self::instance()]);
            } catch (ConnectionException) {
                return ['state' => 'error', 'error' => 'L’API WhatsApp ne répond pas.'];
            }
            if ($res->status() === 404) {
                return ['state' => 'missing'];
            }
            if (! $res->successful()) {
                return ['state' => 'error', 'error' => self::reason($res)];
            }
            $i = $res->json('0') ?? [];

            return ['state' => $i['connectionStatus'] ?? 'close', 'number' => strstr((string) ($i['ownerJid'] ?? ''), '@', true) ?: null, 'name' => $i['profileName'] ?? null];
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
        if (! $res->successful()) {
            throw new RuntimeException(self::reason($res));
        }

        return $number && ! empty($qr['pairingCode']) ? ['code' => $qr['pairingCode']] : array_filter(['qr' => $qr['base64'] ?? null]);
    }

    public static function unlink(): void
    {
        self::api()->delete('/instance/logout/'.self::instance());
        Cache::forget('whatsapp.status');
    }

    /** Sends a text from the linked phone; shows "typing…" for a second first. Throws with a reason in French. */
    public static function send(?string $phone, string $text): void
    {
        $number = self::number($phone) ?? throw new RuntimeException('Ce numéro de téléphone n’est pas valide.');
        if (($state = self::status()['state']) !== 'open') {
            throw new RuntimeException($state === 'error' ? self::status()['error'] : 'WhatsApp n’est pas relié : reliez le téléphone sur la page Prospection WhatsApp.');
        }
        // Cameroon went from 8 to 9 digits (a leading 6) in 2014: some old accounts still answer on the 8-digit number
        $tries = array_unique([$number, preg_replace('/^2376(\d{8})$/', '237$1', $number)]);
        foreach ($tries as $try) {
            $res = self::api(40)->post('/message/sendText/'.self::instance(), ['number' => $try, 'text' => $text, 'delay' => 1200]);
            if ($res->successful()) {
                return;
            }
            if (! str_contains($res->body(), '"exists":false')) {
                break;
            }
        }
        throw new RuntimeException(str_contains($res->body(), '"exists":false') ? 'Ce numéro n’a pas de compte WhatsApp.' : self::reason($res));
    }

    /** Digits WhatsApp understands, with the country code; a 9-digit Cameroon number gets 237. Null when it cannot be a phone. */
    public static function number(?string $phone): ?string
    {
        $digits = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $phone));
        if (strlen($digits) === 9 && in_array($digits[0], ['6', '2'], true)) {
            $digits = '237'.$digits;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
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
            in_array($res->status(), [401, 403]) => 'L’API WhatsApp refuse la clé (EVOLUTION_API_KEY).',
            str_contains($message, 'Connection Closed') => 'WhatsApp n’est pas relié : reliez le téléphone sur la page Prospection WhatsApp.',
            default => 'L’API WhatsApp a répondu '.$res->status().($message ? ' : '.$message : '.'),
        };
    }
}
