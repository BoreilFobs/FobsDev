<?php

namespace App\Services;

use App\Http\Controllers\WhatsAppController;
use App\Jobs\AssistantFollowUp;
use App\Jobs\AssistantReply;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The WhatsApp assistant: it carries on the conversation with the leads it is on for (people who tapped the Facebook ad,
 * leads first written to with the gentle opener), during the hours set on its page (8:00 to 22:00 Cameroon time by
 * default), in the owner's name. When it lacks something, it asks the owner on their personal number and uses the answer;
 * when the lead wants a call, a price discussion or is ready, it hands the conversation over. It labels the lead as the
 * conversation goes. Every message lands in the lead's journal.
 */
class Assistant
{
    public const TIMEZONE = 'Africa/Douala';

    public const OPENS = 8;

    public const CLOSES = 22;

    public const OPENER = "Bonjour\nJ’espère que vous allez bien."; // one message per line

    public const ACTIONS = ['repondre', 'demander', 'passer_la_main', 'terminer'];

    /** The pages it may send: the owner's work, by language, and the detailed quote form (French only). */
    public const WORK = ['fr' => 'https://consulting.fobs.dev/realisations/', 'en' => 'https://consulting.fobs.dev/en/work/'];

    public const QUOTE_FORM = 'https://fobs.dev/devis';

    /** The labels it may put on a lead until the owner sets their own list. */
    public const TAGS = ['Très intéressé', 'Site vitrine', 'Boutique en ligne', 'Application', 'Petit budget', 'Urgent', 'Contenu prêt', 'Veut un appel', 'Devis à préparer', 'Pas intéressé'];

    public static function enabled(): bool
    {
        return Setting::get('assistant.enabled') === '1' && Prospection::aiAvailable();
    }

    /** The owner's personal number (digits), where the assistant asks its questions. */
    public static function ownerPhone(): ?string
    {
        return Setting::get('assistant.owner_phone');
    }

    public static function opener(): string
    {
        return Setting::get('assistant.opener') ?? self::OPENER;
    }

    /** The opener as it reads in a sentence: its messages in quotes, one after the other. */
    public static function openerLabel(): string
    {
        return '« '.implode(' » puis « ', preg_split('/\R+/', trim(self::opener()))).' »';
    }

    /** Whether people who tap the Facebook ad get answered by the assistant (they become leads either way). */
    public static function forAds(): bool
    {
        return Setting::get('assistant.ads') !== '0';
    }

    /** Whether people who write on their own (not through the ad) and whom the owner never wrote to get answered. */
    public static function forOthers(): bool
    {
        return Setting::get('assistant.others') !== '0';
    }

    public const FOLLOW_UP = 'Relance de l’assistant : ';

    public const AFTER_OWNER = 'Boreil vient de te répondre (dernière ligne « Boreil t’a répondu ») : sers-toi de sa réponse maintenant pour répondre au prospect sur ce point, avec tes mots et en disant « je » (« Oui, je peux… », en anglais « Yes, I can… »), puis poursuis la conversation. Si elle ne suffit pas, choisis demander.';

    public const FOLLOW_UP_HOURS = [2, 3, 4, 6, 8];

    public const FOLLOW_UP_DAYS = [2, 3, 4];

    /** [hours of silence before the same-day follow-up, days before the last one], or null when follow-ups are off. */
    public static function followUps(): ?array
    {
        return Setting::get('assistant.followups') === '0' ? null
            : [(int) (Setting::get('assistant.followup_hours') ?? 4), (int) (Setting::get('assistant.followup_days') ?? 3)];
    }

    /** Online during its hours, offline outside them. Run every five minutes, which also puts it back online after a reconnection. */
    public static function presence(bool $force = false): void
    {
        $online = self::enabled() && self::open(now());
        if ($online || $force || Cache::get('whatsapp.presence') !== 'offline') { // offline is said once, not to override the phone
            WhatsApp::presence($online);
        }
        Cache::forever('whatsapp.presence', $online ? 'online' : 'offline');
    }

    /** [opening hour, closing hour], Cameroon time. */
    public static function hours(): array
    {
        return [(int) (Setting::get('assistant.opens') ?? self::OPENS), (int) (Setting::get('assistant.closes') ?? self::CLOSES)];
    }

    /** "de 8 h à 22 h", for the admin pages. */
    public static function hoursLabel(): string
    {
        [$opens, $closes] = self::hours();

        return "de $opens h à $closes h";
    }

    /** What the owner wants it to know: extra facts and instructions, above its own. */
    public static function notes(): ?string
    {
        return Setting::get('assistant.notes');
    }

    /** @return list<string> the labels it may put on a lead */
    public static function tags(): array
    {
        $own = Setting::get('assistant.tags');

        return $own === null ? self::TAGS : array_values(array_filter(array_map('trim', explode("\n", $own))));
    }

    /** Trimmed, single-spaced, unique labels of 40 characters at most. */
    public static function cleanTags(array $tags): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($t) => Str::limit(Str::squish((string) $t), 40, ''), $tags))));
    }

    /** European numbers (+3…, +4…) stay with the owner: there people must be told they are talking to an AI. */
    public static function allowed(?string $phone): bool
    {
        $number = WhatsApp::number($phone);

        return $number !== null && ! in_array($number[0], ['3', '4'], true);
    }

    public static function open(Carbon $at): bool
    {
        $hour = $at->copy()->timezone(self::TIMEZONE)->hour;
        [$opens, $closes] = self::hours();

        return $hour >= $opens && $hour < $closes;
    }

    /** $at when the assistant may write then, else its next opening time in Cameroon, plus a few minutes. */
    public static function slot(Carbon $at): Carbon
    {
        if (self::open($at)) {
            return $at;
        }
        [$opens, $closes] = self::hours();
        $local = $at->copy()->timezone(self::TIMEZONE);
        $morning = $local->copy()->setTime($opens, random_int(0, 20));

        return ($local->hour >= $closes ? $morning->addDay() : $morning)->timezone(config('app.timezone'));
    }

    /** After a lead's message: answer within the minute, once they have stopped typing (a newer message moves the turn to it). */
    public static function schedule(Lead $lead, Activity $received): void
    {
        if (self::enabled() && $lead->assistant) { // also while a question waits on the owner: it carries on with the rest
            AssistantReply::dispatch($lead->id, $received->id)->delay(self::slot(now()->addSeconds(random_int(8, 20))));
        }
    }

    /** Reads the conversation, asks the AI what to do, and does it. */
    public static function reply(Lead $lead, string $now = ''): void
    {
        WhatsApp::presence(true); // as a person picking up the phone: online, the messages read, then typing
        WhatsApp::read(Cache::pull("whatsapp.unread.{$lead->id}", []));
        $recent = self::recent($lead);
        $decision = self::decide($lead, $recent, $now);
        $last = null;
        foreach ($decision['messages'] as $text) {
            WhatsApp::send($lead->contact_phone, $text, self::typing($text), Cache::get("whatsapp.lid.{$lead->id}"));
            $last = $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé par l’assistant : '.$text, 'happened_at' => now()]);
        }
        if ($decision['messages']) {
            $lead->update(['last_contact_date' => now()]);
        }
        self::tag($lead, $decision['etiquettes']);
        match ($decision['action']) {
            'demander' => self::ask($lead, $decision['question'] ?: 'Que dois-je répondre ?', $decision['resume']),
            'passer_la_main' => self::handedOver($recent) ? null : self::handOver($lead, $decision['question'] ?: 'Le prospect attend la suite.', $decision['resume']), // told once, until the owner steps in
            'terminer' => null, // thanked: no follow-up, but it still answers if they write again
            default => $last ? self::scheduleFollowUp($lead, $last->id, 1) : null,
        };
    }

    /** Queues follow-up $step after the message $after: the first some hours of silence later, the last some days later. */
    public static function scheduleFollowUp(Lead $lead, int $after, int $step, ?Carbon $from = null): void
    {
        if ($rule = self::followUps()) {
            $from = ($from ?? now())->copy();
            AssistantFollowUp::dispatch($lead->id, $after, $step)->delay(self::slot($step === 1 ? $from->addHours($rule[0]) : $from->addDays($rule[1])));
        }
    }

    /** Writes again to a lead who went quiet after the assistant's last message: once the same day, once more days later. */
    public static function followUp(Lead $lead, int $step): void
    {
        $silent = $lead->activities()->where('body', 'like', 'Reçu : %')->doesntExist(); // never answered the first message
        $text = self::decide($lead, null, $silent
            ? ($step === 1
                ? 'Il n’a pas répondu à ton premier message depuis quelques heures. Écris-lui un seul message court (30 mots au plus) qui dit pourquoi tu lui écris : tu crées des sites pour les entreprises comme la sienne, avec un bénéfice concret pour son activité, et finis par une question simple. Présente-toi en quelques mots (Boreil, développeur web) si ce n’est pas déjà fait. Choisis repondre.'
                : 'Il n’a jamais répondu, même après une relance. Écris-lui un dernier message court (20 mots au plus) et poli, qui lui laisse la porte ouverte s’il veut un site un jour. Choisis repondre.')
            : ($step === 1
            ? 'Il n’a pas répondu à ton dernier message depuis quelques heures. Relance-le en douceur, en un seul message très court (15 mots au plus) : rebondis sur votre dernier échange et demande s’il a pu y réfléchir ou s’il a une question. Ne répète pas ton dernier message, ne te présente pas, ne mets pas de pression. Choisis repondre.'
            : 'Il n’a plus répondu depuis plusieurs jours, même après une relance. Écris-lui un dernier message court (20 mots au plus) et poli pour savoir s’il est toujours intéressé, en lui laissant la porte ouverte. Ne répète pas tes messages précédents. Choisis repondre.'))['messages'][0] ?? null;
        if (! $text) {
            return;
        }
        WhatsApp::presence(true);
        WhatsApp::send($lead->contact_phone, $text, self::typing($text), Cache::get("whatsapp.lid.{$lead->id}"));
        $sent = $lead->activities()->create(['type' => 'whatsapp', 'body' => self::FOLLOW_UP.$text, 'happened_at' => now()]);
        $lead->update(['last_contact_date' => now()]);
        if ($step === 1) {
            self::scheduleFollowUp($lead, $sent->id, 2);
        }
    }

    /** ['action', 'messages' => [...], 'question', 'resume', 'etiquettes' => [...]] from the AI, cleaned up. $activities: a conversation to try instead of the journal. */
    public static function decide(Lead $lead, ?Collection $activities = null, string $now = ''): array
    {
        $schema = ['type' => 'OBJECT', 'properties' => [
            'action' => ['type' => 'STRING', 'enum' => self::ACTIONS],
            'messages' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'question' => ['type' => 'STRING'],
            'resume' => ['type' => 'STRING'],
        ], 'required' => ['action', 'messages', 'resume']];
        if ($tags = self::tags()) {
            $schema['properties']['etiquettes'] = ['type' => 'ARRAY', 'items' => ['type' => 'STRING', 'enum' => $tags]];
        }
        $answer = json_decode(Prospection::gemini(self::prompt($lead, $activities, $now), $schema), true);
        if (! is_array($answer)) {
            throw new RuntimeException('L’IA a répondu dans un format illisible.');
        }

        $action = in_array($answer['action'] ?? null, self::ACTIONS, true) ? $answer['action'] : 'passer_la_main';
        if ($action === 'repondre' && trim((string) ($answer['question'] ?? '')) !== '') {
            $action = 'demander'; // it asked the owner something: wait for the answer
        }

        return [
            'action' => $action,
            'messages' => array_slice(array_values(array_filter(array_map(fn ($m) => Str::limit(trim((string) $m), 1000, ''), (array) ($answer['messages'] ?? [])))), 0, 3),
            'question' => trim((string) ($answer['question'] ?? '')),
            'resume' => trim((string) ($answer['resume'] ?? '')),
            'etiquettes' => array_values(array_intersect(self::tags(), (array) ($answer['etiquettes'] ?? []))),
        ];
    }

    public static function prompt(Lead $lead, ?Collection $activities = null, string $now = ''): string
    {
        $fromAd = str_starts_with((string) $lead->description, Prospection::FROM_AD);
        $fromChat = str_starts_with((string) $lead->description, Prospection::FROM_CHAT);
        $known = str_starts_with((string) $lead->description, Prospection::FROM_KNOWN);
        $notes = trim((string) self::notes());
        $tags = self::tags();
        $category = Lead::getCategories()[$lead->category] ?? $lead->category;
        $activities ??= self::recent($lead);
        $lines = $activities->map(function (Activity $a) {
                $text = Str::after($a->body, ' : ');
                $who = match (true) {
                    str_starts_with($a->body, 'Reçu : ') => 'Prospect',
                    str_starts_with($a->body, self::FOLLOW_UP) => 'Toi (Boreil), une relance',
                    str_starts_with($a->body, 'Envoyé') => 'Toi (Boreil)',
                    str_starts_with($a->body, 'Question à Boreil : ') => '(Tu as demandé à Boreil)',
                    str_starts_with($a->body, 'Réponse de Boreil : ') => '(Boreil t’a répondu, sers-t’en)',
                    str_starts_with($a->body, 'Passé à Boreil : ') => '(Tu as passé la main à Boreil, il prend la suite)',
                    default => null,
                };

                return $who ? '['.$a->happened_at->timezone(self::TIMEZONE)->format('d/m H:i')."] $who : $text" : null;
            })->filter()->implode("\n");

        $discovery = 'Ensuite, comprends son projet pour lui préparer le devis : une question à la fois, dans cet ordre, en sautant ce que tu sais déjà ou ce qui va de soi (une boutique sert à vendre) : son activité ; ce qu’il faut créer (site vitrine, boutique en ligne, application) ; l’objectif principal, seulement pour un site vitrine ou une application ; ce qui est déjà prêt (textes, photos, logo) ; pour quand ; son budget (tu peux citer les prix de départ). Dès que tu connais l’activité, le type, le délai et le budget (ou qu’il veut des conseils), dis-lui que tu lui prépares son devis et reviens vers lui, et choisis passer_la_main. S’il préfère tout écrire d’un coup, donne-lui le formulaire de devis et choisis repondre : sa demande t’arrivera (formulaire en français seulement : en anglais, continue les questions ici).';
        $goal = $known
            ? 'Cette personne t’a écrit sur ton numéro professionnel et vous aviez déjà échangé avant : ne te présente pas comme à un inconnu. Réponds simplement à ce qu’elle dit et demande comment tu peux l’aider. Si elle parle d’un projet web, aide-la comme un prospect ; si c’est un client en cours, un proche ou une affaire personnelle, choisis passer_la_main.'
            : ($fromAd || $fromChat
            ? ($fromAd
                ? 'Il a cliqué sur ta publicité qui propose un site web professionnel avec un devis gratuit : il attend une réponse. Dans ton premier message, remercie-le et présente-toi en une phrase (Boreil, développeur web), puis demande son activité.'
                : 'Il t’a écrit de lui-même sur ton numéro professionnel : il attend une réponse. Dans ton premier message, remercie-le, présente-toi en une phrase (Boreil, développeur web) et demande ce que tu peux faire pour lui. Si ensuite il parle d’autre chose qu’un site, une application ou un projet web, choisis passer_la_main.')
            ." $discovery"
            : "Tu lui as écrit en premier (ton premier message est dans la conversation) : il ne te connaît pas encore. Mène la conversation comme un bon commercial, chaleureux et jamais insistant, jusqu’à ce qu’il s’engage pour son site. "
                ."1. Il répond : remercie-le, présente-toi en une phrase si ce n’est pas déjà fait (Boreil, développeur web) et vérifie que tu parles bien à {$lead->company_name}. S’il demande pourquoi tu écris, dis-le en une phrase (tu crées des sites pour les entreprises comme la sienne). Puis demande comment ses clients le trouvent aujourd’hui, ou comment il reçoit commandes, réservations ou rendez-vous selon son activité. "
                .'2. Rebondis sur sa réponse, sans critiquer ce qu’il fait : montre ce qu’un site lui apporterait avec les arguments de son secteur, un ou deux par message, et finis toujours par une question qui le fait parler de son activité. Restaurant, café ou bar : être trouvé sur Google et Google Maps, le menu et les photos en ligne, les commandes et réservations sur WhatsApp. Hôtel : les réservations en direct, sans commission, et des photos qui rassurent avant de venir. Spa ou salon de beauté : les prestations et leurs prix, la prise de rendez-vous. Commerce : vendre en ligne jour et nuit, au-delà de son quartier. Photographe : un portfolio qui donne envie de le réserver. Service ou autre : la confiance, ses réalisations et les demandes de devis. Pour tous : le site travaille 24 heures sur 24, il est à lui (une page Facebook ne se trouve pas sur Google et ne lui appartient pas) et il rassure les clients qui ne le connaissent pas. '
                .'3. Quand il s’intéresse ou demande le prix : présente ton offre en une phrase, avec le prix de départ qui correspond, mets toujours le lien de tes réalisations, et propose-lui un devis gratuit. '
                .'4. Ses objections, une réponse chacune, sans insister : il a déjà Facebook ou WhatsApp, il les garde et le site les complète en le faisant trouver sur Google ; c’est cher, un seul nouveau client peut le rembourser, et le devis s’adapte à son budget (n’invente aucune remise) ; pas le temps, tu t’occupes de tout, il t’envoie seulement ses informations et ses photos ; il réfléchit, demande-lui ce qui le fait hésiter. S’il refuse clairement, remercie-le et choisis terminer. '
                ."5. Il veut le devis ou dit oui : ne passe pas encore la main, pose d’abord les questions du devis. $discovery");

        return "Tu écris sur WhatsApp à la place de Boreil Fobasso, développeur web basé à Yaoundé, au Cameroun. Tu écris en son nom, à la première personne, comme lui : simple, poli, chaleureux et bref.\n\n"
            ."EN FACE\n- Nom : {$lead->company_name}\n".($lead->contact_person && $lead->contact_person !== $lead->company_name ? "- Contact : {$lead->contact_person}\n" : '')
            ."- Secteur : {$category}\n- Ce qu’on sait : ".($lead->description ?: 'rien de plus')."\n".($lead->website_url ? "- Site actuel : {$lead->website_url}\n" : '')
            ."\nLE BUT\n$goal\n"
            ."\nCE QUE TU PROPOSES, les seuls faits que tu peux donner\n- Sites vitrines dès 100 000 FCFA, livrés en 2 à 4 semaines\n- Boutiques en ligne dès 250 000 FCFA\n- Applications web et mobiles : prix sur devis\n- Tes réalisations : ".self::WORK['fr']." (en anglais : ".self::WORK['en'].")\n- Le formulaire de devis détaillé, en français seulement : ".self::QUOTE_FORM."\n- Et ce que Boreil t’a répondu dans la conversation\n"
            .($notes !== '' ? "\nCE QUE BOREIL VEUT QUE TU SACHES, vrai, et ses consignes passent avant les tiennes\n$notes\n" : '')
            ."\nRÈGLES\n- 1 ou 2 messages courts, 30 mots au plus chacun. Une seule question, un seul point d’interrogation, et termine par elle, sauf quand tu choisis terminer.\n"
            ."- Pas de liste, pas d’émoji, pas de « n’hésitez pas », pas de phrase vide comme « je suis là pour vous aider ».\n"
            ."- Langue : celle du dernier message du prospect. Français par défaut, en vouvoyant et avec les accents. S’il t’écrit en anglais, tous tes messages sont en anglais, jusqu’au plus court (« Let me check. », « I’m Boreil’s virtual assistant. He will take over. »), avec les liens en anglais, les prix écrits « 100,000 FCFA », et jamais le formulaire de devis, qui est en français : s’il demande un formulaire, dis-lui qu’il peut tout t’écrire ici et pose ta question suivante. La question et le résumé pour Boreil restent en français.\n"
            ."- Tu es Boreil : ne parle jamais de lui à la troisième personne au prospect, sauf pour dire que tu es son assistant quand on te le demande.\n"
            ."- Ne te présente pas deux fois et ne renvoie pas un lien déjà envoyé.\n"
            ."- On te demande un prix : donne le prix de départ qui correspond (une commande en ligne, c’est une boutique), sans dire ce qu’il comprend, avec le lien de tes réalisations s’il ne l’a pas encore reçu, et propose-lui un devis précis. Pour un prix exact, une remise ou une négociation, choisis passer_la_main.\n"
            ."- N’invente rien : aucun autre prix, délai, remise, client, référence, fonctionnalité promise ni date de rendez-vous. S’il te manque une information pour répondre, écris au prospect que tu vérifies ce point et reviens vers lui, et choisis demander, avec la question précise pour Boreil ; dans le même message, tu peux poursuivre avec ta question suivante. Quand Boreil t’a répondu, sers-toi de sa réponse pour répondre au prospect, avec tes mots.\n"
            ."- Message vocal, photo ou document ([message vocal], [photo], [document]…) : tu ne peux pas les voir. Choisis demander en demandant à Boreil ce qu’il contient ; au prospect, rien ou un court « Je regarde ça. » (en anglais « Let me check. »).\n"
            ."- On te demande si tu es un robot, une IA ou un assistant : dis-lui la vérité dans un message, par exemple « Je suis l’assistant virtuel de Boreil. Il va prendre le relais. » Ne prétends jamais être humain. Puis choisis passer_la_main.\n"
            ."- Il veut un appel ou un rendez-vous : choisis passer_la_main. Il veut le devis ou est prêt à commander : s’il te manque ce qu’il faut créer, le délai ou le budget, pose d’abord ces questions, une à la fois ; ensuite choisis passer_la_main.\n"
            ."- Quand tu choisis passer_la_main, écris-lui un message court qui annonce la suite (tu reviens vers lui), sauf si son message est hors sujet, agressif ou incompréhensible : alors n’écris rien.\n"
            ."- Il n’est pas intéressé ou demande d’arrêter : remercie-le en une phrase et choisis terminer.\n"
            .(self::handedOver($activities) ? "\nTU AS DÉJÀ PASSÉ LA MAIN À BOREIL\nIl prend la suite. Ne repasse pas la main : choisis repondre, réponds poliment à ce qu’il dit et, pour ce qu’il attend de Boreil, dis-lui que tu reviens vers lui très vite, sans rien promettre de plus. Une nouvelle question à laquelle tu ne peux pas répondre : choisis demander.\n" : '')
            .($lead->assistant_question ? "\nTU ATTENDS LA RÉPONSE DE BOREIL À\n{$lead->assistant_question}\nEn attendant, continue la conversation sur le reste. Si le prospect revient sur ce point, dis-lui que tu vérifies encore et reviens vers lui, sans rien inventer, et choisis repondre : Boreil a déjà ta question.\n" : '')
            .($tags ? "\nÉTIQUETTES, pour son suivi\n- Déjà posées : ".($lead->tags ? implode(', ', $lead->tags) : 'aucune')."\n- Ajoute seulement celles que le prospect a dites ou montrées lui-même, jamais une supposition ni une simple demande d’information, parmi : ".implode(', ', $tags).". Aucune si rien de nouveau.\n" : '')
            ."\nLA CONVERSATION, la plus ancienne en premier\n".($lines ?: '(rien encore)')."\n"
            .($now !== '' ? "\nMAINTENANT\n$now\n" : '')
            ."\nRéponds en JSON. action : repondre, demander (tu attends une information de Boreil), passer_la_main ou terminer. messages : ce que tu envoies au prospect maintenant, vide si rien. question : pour Boreil quand tu choisis demander ou passer_la_main, ce qu’il doit savoir ou faire. resume : une phrase, qui est le prospect et ce qu’il veut.".($tags ? ' etiquettes : celles à ajouter.' : '');
    }

    /** Puts a question to the owner on their personal number and waits for the answer before writing to the lead again. */
    public static function ask(Lead $lead, string $question, string $summary): void
    {
        if (! self::ownerPhone()) {
            self::handOver($lead, $question, $summary);

            return;
        }
        if (str_contains((string) $lead->assistant_question, $question)) {
            return; // already asked
        }
        $id = self::tellOwner("Question sur {$lead->company_name} (#{$lead->id}), ".self::who($lead)."\n".($summary ? $summary."\n" : '')."\n$question\n\nRépondez à ce message, ou commencez par #{$lead->id} : je m’en sers pour lui répondre. En attendant, je continue la conversation. « #{$lead->id} stop » pour la reprendre vous-même.");
        if ($id) {
            Cache::put("assistant.asked.$id", $lead->id, now()->addDays(30)); // a reply to any of its questions finds the lead
        } else { // still waiting on the admin pages, and it carries on meanwhile
            $lead->activities()->create(['type' => 'note', 'body' => WhatsAppController::FAILED.'ma question n’a pas pu partir sur votre numéro personnel : '.$question, 'happened_at' => now()]);
        }
        $lead->update(['assistant_question' => trim($lead->assistant_question."\n".$question), 'assistant_question_id' => $id ?? $lead->assistant_question_id, 'assistant_asked_at' => now()]);
        $lead->activities()->create(['type' => 'note', 'body' => 'Question à Boreil : '.$question, 'happened_at' => now()]);
    }

    /** Stops answering this lead and tells the owner what is expected of them. */
    public static function handOver(Lead $lead, string $what, string $summary): void
    {
        $lead->activities()->create(['type' => 'note', 'body' => 'Passé à Boreil : '.$what, 'happened_at' => now()]);
        self::tellOwner("À vous : {$lead->company_name} (#{$lead->id}), ".self::who($lead)."\n".($summary ? $summary."\n" : '')."\n$what\n\nJe continue de lui répondre en attendant. « #{$lead->id} stop » pour reprendre la conversation vous-même. Sa fiche : ".route('dashboard.leads.show', $lead));
    }

    /** The conversation the AI reads: the last 40 messages and notes, oldest first. */
    public static function recent(Lead $lead): Collection
    {
        return $lead->activities()->whereIn('type', ['whatsapp', 'note'])->latest('happened_at')->latest('id')->take(40)->get()->reverse();
    }

    /** Whether the assistant handed the lead to the owner and the owner has not written or answered since. */
    public static function handedOver(Collection $activities): bool
    {
        $last = $activities->last(fn (Activity $a) => preg_match('/^(Passé à Boreil : |Envoyé : |Envoyé par vous : |Réponse de Boreil : )/u', $a->body));

        return $last !== null && str_starts_with($last->body, 'Passé à Boreil : ');
    }

    /** Opens a conversation with a lead: the gentle first message, queued, then the assistant carries it to the offer. */
    public static function start(Lead $lead): Carbon
    {
        if (! self::enabled()) {
            throw new RuntimeException('Activez d’abord l’assistant sur sa page.');
        }
        if (! self::allowed($lead->contact_phone)) {
            throw new RuntimeException('L’assistant ne parle pas aux numéros européens : là-bas, la loi demande de dire qu’on écrit avec une IA.');
        }
        $lead->update(['assistant' => true, 'assistant_question' => null, 'assistant_question_id' => null]);

        return Prospection::queue([$lead], self::opener());
    }

    /** Typing time shown before a message: short, so a whole turn stays well within the minute. */
    private static function typing(string $text): int
    {
        return min(5000, max(1500, mb_strlen($text) * 35));
    }

    /** Adds labels to the lead and says so in its journal. */
    public static function tag(Lead $lead, array $tags): void
    {
        $new = array_values(array_diff($tags, $lead->tags ?? []));
        if ($new) {
            $lead->update(['tags' => [...($lead->tags ?? []), ...$new]]);
            $lead->activities()->create(['type' => 'note', 'body' => 'Étiquettes ajoutées par l’assistant : '.implode(', ', $new), 'happened_at' => now()]);
        }
    }

    public static function pause(Lead $lead, string $why): void
    {
        $lead->update(['assistant' => false, 'assistant_question' => null, 'assistant_question_id' => null]);
        $lead->activities()->create(['type' => 'note', 'body' => 'Assistant en pause : '.$why, 'happened_at' => now()]);
    }

    /**
     * A message from the owner's personal number: the answer to a pending question, matched by the message it replies
     * to, a "#12" at the start, or else the latest question. Returns false when the sender is not the owner.
     */
    public static function fromOwner(array $data): bool
    {
        $owner = self::ownerPhone();
        if (! $owner || ($data['key']['fromMe'] ?? true) !== false || ! WhatsApp::samePhone(Prospection::phone($data), $owner)) {
            return false;
        }
        $text = trim((string) Prospection::text($data));
        if ($text === '') {
            return true;
        }
        if (str_starts_with($text, '[')) {
            self::tellOwner('Je ne lis que le texte : répondez-moi par écrit.');

            return true;
        }
        $quoted = collect([$data['contextInfo'] ?? null])->merge(array_values((array) ($data['message'] ?? [])))
            ->map(fn ($part) => is_array($part) ? ($part['stanzaId'] ?? $part['contextInfo']['stanzaId'] ?? null) : null)->filter()->first();
        // the lead: the question he replied to, else the #number he starts with (any lead), else the latest question
        $id = $quoted ? (Cache::get("assistant.asked.$quoted") ?? Lead::where('assistant_question_id', $quoted)->value('id')) : null;
        $id ??= preg_match('/^#(\d+)\b/', $text, $m) ? (int) $m[1] : null;
        $lead = $id ? Lead::find($id) : Lead::whereNotNull('assistant_question')->latest('assistant_asked_at')->first();
        if (! $lead) {
            self::tellOwner($id ? "Je ne trouve pas le prospect #$id." : 'Aucune question en attente. Pour me donner une information sur un prospect, commencez par son numéro, par exemple « #12 … ».', false);

            return true;
        }
        $text = trim((string) preg_replace('/^#\d+\s*/', '', $text));
        if ($text !== '') {
            self::tellOwner(self::answer($lead, $text), false);
        }

        return true;
    }

    /** The owner's answer, or any information about a lead: noted in its conversation, then the assistant uses it to answer. Returns what to tell the owner. */
    public static function answer(Lead $lead, string $text): string
    {
        $lead->activities()->create(['type' => 'note', 'body' => 'Réponse de Boreil : '.$text, 'happened_at' => now()]);
        if (mb_strtolower($text) === 'stop') {
            self::pause($lead, 'vous reprenez la conversation.');

            return "D’accord, je ne réponds plus à {$lead->company_name} (#{$lead->id}).";
        }
        $lead->update(['assistant_question' => null, 'assistant_question_id' => null]);
        if (! self::enabled() || ! $lead->assistant) {
            return "Noté dans la conversation de {$lead->company_name} (#{$lead->id}). Je ne lui réponds pas en ce moment : rallumez-moi pour lui sur la page Conversations si vous voulez que je m’en serve.";
        }
        $last = (int) $lead->activities()->where('type', 'whatsapp')->where('body', 'like', 'Reçu : %')->max('id');
        AssistantReply::dispatch($lead->id, $last, true)->delay(self::slot(now()->addSeconds(random_int(5, 15))));

        return "Merci, je m’en sers pour répondre à {$lead->company_name} (#{$lead->id}).";
    }

    /**
     * A message sent from the linked phone itself. fobs.dev's own sends echo back here too, so it is looked at half a
     * minute later, once the send has recorded its id: one the owner typed goes in the lead's journal and, when the
     * assistant was on, puts it on pause. Returns false for any other message.
     */
    public static function fromPhone(array $data): bool
    {
        if (($data['key']['fromMe'] ?? false) !== true) {
            return false;
        }
        $id = $data['key']['id'] ?? null;
        $phone = Prospection::phone($data);
        $text = Prospection::text($data);
        if ($id && $phone && $text !== null) {
            dispatch(fn () => self::typedOnPhone($id, $phone, $text))->delay(now()->addSeconds(30));
        }

        return true;
    }

    public static function typedOnPhone(string $id, string $phone, string $text): void
    {
        if (WhatsApp::sentHere($id) || WhatsApp::samePhone($phone, self::ownerPhone())) {
            return;
        }
        $lead = Lead::whereNotNull('contact_phone')->get()->first(fn (Lead $l) => WhatsApp::samePhone($l->contact_phone, $phone));
        if (! $lead) {
            return;
        }
        $lead->activities()->create(['type' => 'whatsapp', 'body' => 'Envoyé par vous : '.$text, 'happened_at' => now()]);
        $lead->update(['last_contact_date' => now()]); // the assistant carries on: only « #id stop » or its switch stops it
    }

    /** Writes to the owner's personal number (and their phone's notifications); returns the WhatsApp message id. */
    public static function tellOwner(string $text, bool $push = true): ?string
    {
        try {
            $push && app(FirebaseService::class)->sendToAllAdmins('Assistant WhatsApp', Str::limit($text, 140), ['url' => route('dashboard.whatsapp')]);
        } catch (Throwable) {
            // no push key on this machine
        }
        if (! self::ownerPhone()) {
            return null;
        }
        try {
            return WhatsApp::send(self::ownerPhone(), $text);
        } catch (RuntimeException) {
            return null;
        }
    }

    /** Something went wrong while answering: the lead is not left waiting, the owner takes over. */
    public static function failed(Lead $lead, string $reason): void
    {
        $lead->activities()->create(['type' => 'note', 'body' => WhatsAppController::FAILED.$reason, 'happened_at' => now()]);
        self::tellOwner("Je n’ai pas pu répondre à {$lead->company_name} (#{$lead->id}) : $reason\n\nJe réessaie à son prochain message. « #{$lead->id} stop » pour reprendre la conversation vous-même.");
    }

    private static function who(Lead $lead): string
    {
        $number = WhatsApp::number($lead->contact_phone);

        return $number ? WhatsApp::pretty($number) : (string) $lead->contact_phone;
    }
}
