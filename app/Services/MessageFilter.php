<?php

namespace App\Services;

use App\Models\Contact;
use Illuminate\Support\Facades\Validator;

/**
 * Sorts contact messages. A message with any flag goes to "Non importants" in the dashboard.
 * The rules come from the spam fobs.dev actually received in 2025 and 2026.
 */
class MessageFilter
{
    public const LABELS = [
        'email' => 'Adresse e-mail injoignable',
        'test' => 'Message de test ou vide',
        'gibberish' => 'Texte sans sens',
        'name' => 'Nom suspect',
        'links' => 'Liens suspects',
        'money' => 'Gains, crypto ou jeux',
        'pitch' => 'Démarchage commercial',
        'script' => 'Alphabet inattendu',
        'repeat' => 'Envoyé en série ou en double',
    ];

    // phrases lifted from the spam received; kept narrow so a client asking about SEO, crypto or a budget stays important
    private const MONEY = '/jackpot|\bbtc\b|promo code|withdraw|\$\s?\d{1,3}(,\d{3}){2,}|you(\'|’)?ve (won|earned|been granted)|\bwinner\b|iphone \d+ pro|playstation|lamborghini/iu';

    private const PITCH = '/backlink|search index|semrush|\bseo (issues|strateg)|google (spam|ranking)|website traffic|more customers|dear webmaster|explainer video|answer engine|monkey digital|\baeo\b|bulk (supply|order)|financing (from|solutions)|investment (fund|initiative|opportunit|discussion)|(private|an) investor|funding opportunit|growth capital|business cooperation|contact forms|newsletter subscription|garment/iu';

    /** Domain => can it receive mail, so a long run does one DNS lookup per domain. */
    private static array $domains = [];

    /** @return list<string> keys of LABELS, empty for a message that looks real. $id: when re-sorting a stored message. */
    public static function flags(string $name, string $email, string $subject, string $message, ?int $id = null): array
    {
        $body = mb_strtolower(trim($message));
        $text = $subject."\n".$message;
        $words = preg_replace('~https?://\S+|www\.\S+~i', ' ', $name.' '.$text);
        $links = preg_match_all('~https?://\S+|www\.\S+~i', $text); // one per address, even https://www.…
        $letters = preg_match_all('/\p{L}/u', $text);

        $flags = array_keys(array_filter([
            'email' => ! self::deliverable($email),
            'test' => mb_strlen($body) < 10 || preg_match('/^\W*(test(ing)?|essai)\W*$/u', $body),
            // keyboard mash: 25-letter "words", or letter pairs no language uses
            'gibberish' => preg_match('/[\p{L}\p{N}]{25,}/u', $words) || preg_match_all('/jw|wj|jf|qw|wq|jd|fk|hq|fq|qf|qj|jq|xj|jx|zx|xz/i', $words) >= 3,
            'name' => preg_match('~https?://|www\.|[<>*]|\d{4,}~i', $name),
            'links' => $links >= 3 || preg_match('~(https?://|www\.)(t\.me|telegra\.ph|bit\.ly|tinyurl\.com)/~i', $text),
            'money' => preg_match(self::MONEY, $text),
            'pitch' => preg_match(self::PITCH, $text),
            'script' => $letters >= 8 && preg_match_all('/\p{Latin}/u', $text) / $letters < 0.5,
            // spam bots reuse a name with a new address each time, or send the same text again; people do neither
            'repeat' => Contact::where('name', $name)->where('email', '!=', $email)->distinct()->count('email') >= 2
                || Contact::where('email', $email)->where('message', $message)->when($id, fn ($q) => $q->where('id', '<', $id))->exists(),
        ]));

        return $flags;
    }

    /** The domain must exist and accept mail. Same check as the form's email:dns rule. */
    public static function deliverable(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '@', 1));

        return self::$domains[$domain] ??= Validator::make(['e' => "postmaster@{$domain}"], ['e' => 'email:rfc,dns'])->passes();
    }
}
