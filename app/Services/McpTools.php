<?php

namespace App\Services;

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\TaskController;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PortfolioItem;
use App\Models\Project;
use App\Models\Quote;
use App\Models\RecurringExpense;
use App\Models\Setting;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Everything the admin can do by hand, as tools for the "Accès IA" endpoint (McpController).
 * name => [description, JSON schema of the arguments, handler, kind]; kind is read, add, change or delete.
 * Managing the AI key itself is left out on purpose: only the owner, logged in, can do that.
 */
class McpTools
{
    /** The records `get` and `delete` know, by the name the assistant uses. */
    private const TYPES = [
        'task' => Task::class, 'project' => Project::class, 'lead' => Lead::class, 'quote' => Quote::class,
        'message' => Contact::class, 'journal_entry' => Activity::class, 'payment' => Payment::class,
        'expense' => Expense::class, 'recurring_expense' => RecurringExpense::class, 'portfolio_item' => PortfolioItem::class, 'sprint' => Sprint::class,
    ];

    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function all(): array
    {
        $date = ['type' => 'string', 'description' => 'YYYY-MM-DD'];
        $dateOrNull = ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD, or null to remove it'];
        $str = ['type' => 'string'];
        $strOrNull = ['type' => ['string', 'null']];
        $int = ['type' => 'integer'];
        $num = ['type' => 'number', 'minimum' => 0];
        $bool = ['type' => 'boolean'];
        $limit = fn (int $max) => ['type' => 'integer', 'minimum' => 1, 'maximum' => $max];
        $enum = fn (array $values, string $note = '') => ['type' => 'string', 'enum' => array_values($values)] + ($note ? ['description' => $note] : []);
        $obj = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props ?: new \stdClass] + ($required ? ['required' => $required] : []);
        $about = ['type' => 'string', 'description' => 'What it belongs to: "project:ID", "lead:ID" or "quote:ID"'];
        $urls = ['type' => 'array', 'items' => ['type' => 'string', 'description' => 'https URL of a JPEG, PNG, GIF or WebP image, at most 2 MB']];

        $taskProps = [
            'title' => $str,
            'notes' => $strOrNull + ['description' => 'The description, in French: what to do, why, how to know it is done'],
            'status' => $enum(array_keys(Task::STATUSES), 'a_faire = to do, en_cours = in progress, en_revue = in review, bloque = blocked, fait = done'),
            'priority' => $enum(array_keys(Task::PRIORITIES)),
            'type' => $enum(array_keys(Task::TYPES), 'tache = task, fonctionnalite = feature, bug, amelioration = improvement, contenu = content'),
            'estimate' => ['type' => ['number', 'null'], 'minimum' => 0, 'description' => 'Hours'],
            'due_on' => $dateOrNull,
            'sprint_id' => ['type' => ['integer', 'null'], 'description' => 'A sprint of the project (list_sprints), or null for the backlog'],
            'checklist' => ['type' => 'array', 'items' => $obj(['text' => $str, 'done' => $bool], ['text']), 'description' => 'Sub-tasks'],
        ];
        $projectProps = [
            'title' => $str,
            'client_name' => $strOrNull + ['description' => 'Leave empty for an internal project (no client)'],
            'client_email' => $strOrNull, 'client_phone' => $strOrNull,
            'amount' => $num + ['description' => 'Agreed price, 0 for an internal project'],
            'status' => $enum(array_keys(Project::STATUSES), 'en_cours = in progress, livre = delivered, annule = cancelled'),
            'starts_on' => $dateOrNull, 'due_on' => $dateOrNull + ['description' => 'Delivery date, YYYY-MM-DD or null'],
            'notes' => $strOrNull,
        ];
        $portfolioProps = [
            'title' => $str, 'slug' => $str + ['description' => 'Address of the public page, /portfolio/{slug}; made from the title if left out'],
            'category' => $str + ['description' => 'For example "Développement web et mobile"'],
            'client' => $strOrNull, 'project_date' => $strOrNull + ['description' => 'Free text, for example "Mars 2025"'],
            'project_url_external' => $strOrNull + ['description' => 'Live site URL'], 'project_url_external_text' => $strOrNull,
            'description' => $str + ['description' => 'Short text shown on the card'],
            'overview' => $strOrNull, 'overview_additional' => $strOrNull, 'url' => $strOrNull + ['description' => 'Internal link, for example /FobsSMS'],
            'features' => ['type' => 'array', 'items' => $obj(['icon' => $str + ['description' => 'Bootstrap icon class, for example bi-shield-check'], 'title' => $str, 'description' => $str], ['title'])],
            'technologies' => ['type' => 'array', 'items' => $str],
            'is_active' => $bool + ['description' => 'Shown on the public site'], 'order' => $int + ['description' => 'Position, smallest first'],
        ];

        return [
            /* ---------- Read ---------- */
            'today' => ['The day: late and due tasks, lead follow-ups, the next 7 days, new quote requests and messages, deliveries, this month’s money. Start here.', $obj([]), fn () => $this->today(), 'read'],

            'tasks_by_project' => ['Open tasks grouped by project, like a Notion board: every project in progress (client or internal), then leads and quotes with tasks, then tasks about nothing. Shows done/total per group.', $obj([]), fn () => $this->tasksByProject(), 'read'],

            'list_tasks' => ['List tasks, open ones first by due date.', $obj([
                'status' => $enum(['open', 'done', 'all', ...array_keys(Task::STATUSES)], 'open (default, everything not done), done, all, or one workflow status'),
                'about' => ['type' => 'string', 'description' => '"project:ID", "lead:ID", "quote:ID", or "none" for tasks about nothing'],
                'sprint' => ['type' => 'string', 'description' => 'A sprint id, or "backlog" for the tasks of no sprint'],
                'limit' => $limit(200),
            ]), fn ($a) => $this->listTasks($a), 'read'],

            'list_sprints' => ['Sprints of a project, with their dates, goal, state and task counts. The current one is the board the owner opens first.', $obj([
                'project_id' => $int,
            ], ['project_id']), fn ($a) => $this->listSprints($a), 'read'],

            'list_projects' => ['List projects (client work and internal ones) with price, paid, balance and delivery date.', $obj([
                'status' => $enum([...array_keys(Project::STATUSES), 'all'], 'Default en_cours'),
            ]), fn ($a) => $this->listProjects($a), 'read'],

            'list_leads' => ['Find leads (businesses to win as clients) by name, contact, e-mail or phone, and/or by status, priority or category.', $obj([
                'query' => $str, 'status' => $enum(array_keys(Lead::getStatuses())), 'priority' => $enum(array_keys(Lead::getPriorities())),
                'category' => $enum(array_keys(Lead::getCategories())), 'follow_up_due' => $bool + ['description' => 'Only leads whose follow-up date is today or past'],
                'tag' => $str + ['description' => 'Only leads with this label'], 'limit' => $limit(200),
            ]), fn ($a) => $this->listLeads($a), 'read'],

            'list_quotes' => ['List quote requests sent through the website form.', $obj([
                'status' => $enum(array_keys(Quote::STATUSES)), 'query' => $str + ['description' => 'Name, e-mail, phone or company'], 'limit' => $limit(100),
            ]), fn ($a) => $this->listQuotes($a), 'read'],

            'list_messages' => ['List messages from the website contact form. "important" holds real messages; "other" holds what the filter set aside (tests, bots, undeliverable e-mails).', $obj([
                'tab' => $enum(['important', 'other'], 'Default important'), 'status' => $enum(['nouveau', 'lu', 'repondu']),
                'query' => $str, 'limit' => $limit(100),
            ]), fn ($a) => $this->listMessages($a), 'read'],

            'money_summary' => ['A month of money: income, spending by category, result, every payment and expense with its id, money still to receive, recurring costs, the currency.', $obj([
                'month' => $str + ['description' => 'YYYY-MM, default this month'],
            ]), fn ($a) => $this->moneySummary($a), 'read'],

            'list_portfolio' => ['List the portfolio items shown on fobs.dev, in display order.', $obj([]), fn () => $this->listPortfolio(), 'read'],

            'get' => ['Everything about one record: a lead or project with its journal, tasks and payments, a full quote request, a full message (opening a new message marks it read), a portfolio item…', $obj([
                'type' => $enum(array_keys(self::TYPES)), 'id' => $int,
            ], ['type', 'id']), fn ($a) => $this->get($a), 'read'],

            /* ---------- Tasks and projects ---------- */
            'add_task' => ['Add a task, written like a sprint ticket: a clear title, a description of what to do and how to know it is done, a type, a priority, an estimate in hours, sub-tasks. Put it in a project (about) and, if it is planned now, in a sprint. It shows with an “Ajoutée par l’IA” badge.', $obj($taskProps + ['about' => $about], ['title']), fn ($a) => $this->addTask($a), 'add'],

            'update_task' => ['Change a task: any field, its status on the board (status: fait marks it done), its project or sprint. checklist replaces the whole list; to tick one item, send the list with that item done.', $obj(['id' => $int] + $taskProps + [
                'about' => ['type' => ['string', 'null'], 'description' => '"project:ID", "lead:ID", "quote:ID", or null for no project'],
                'done' => $bool + ['description' => 'Shortcut: true sets status fait, false sets a_faire'],
            ], ['id']), fn ($a) => $this->updateTask($a), 'change'],

            'add_sprint' => ['Start a sprint on a project: one or two weeks of work around a goal. Then put tasks in it with sprint_id.', $obj([
                'project_id' => $int, 'name' => $str + ['description' => 'Default "Sprint N"'], 'goal' => $str,
                'starts_on' => $date + ['description' => 'Default today'], 'ends_on' => $date + ['description' => 'Default two weeks after the start'],
            ], ['project_id']), fn ($a) => $this->addSprint($a), 'add'],

            'update_sprint' => ['Change a sprint’s name, dates or goal, or close it (close: true). On closing, the tasks not done go to move_to (another open sprint of the project) or back to the backlog.', $obj([
                'id' => $int, 'name' => $str, 'goal' => $strOrNull, 'starts_on' => $date, 'ends_on' => $date,
                'close' => $bool, 'move_to' => $int + ['description' => 'With close: the sprint that receives the unfinished tasks'],
            ], ['id']), fn ($a) => $this->updateSprint($a), 'change'],

            'add_project' => ['Create a project. A client project usually comes from a lead or a quote: give lead_id or quote_id and the client details are filled in, and that lead or quote moves to signed. For an internal project (a product of your own), give only a title.', $obj($projectProps + [
                'lead_id' => $int, 'quote_id' => $int,
            ], ['title']), fn ($a) => $this->addProject($a), 'add'],

            'update_project' => ['Change a project. Setting status livre (delivered) also moves its lead and quote forward.', $obj(['id' => $int] + $projectProps, ['id']), fn ($a) => $this->updateProject($a), 'change'],

            'add_payment' => ['Record money received for a project. Returns the receipt number and the receipt page.', $obj([
                'project_id' => $int, 'amount' => $num, 'method' => $enum(array_keys(Payment::METHODS)),
                'paid_on' => $date + ['description' => 'Default today'], 'note' => $str,
            ], ['project_id', 'amount', 'method']), fn ($a) => $this->addPayment($a), 'add'],

            'log_exchange' => ['Record a call, WhatsApp, e-mail, meeting or note in the journal of a project, lead or quote. On a lead it sets the last contact date and replaces the next follow-up; elsewhere a follow-up becomes a task.', $obj([
                'about' => $about, 'type' => $enum(array_keys(Activity::TYPES), 'appel = call, rdv = meeting'),
                'body' => $str + ['description' => 'What was said or decided, in French'],
                'happened_on' => $date + ['description' => 'Default today'], 'follow_up_on' => $date + ['description' => 'Next follow-up, today or later'],
            ], ['about', 'type']), fn ($a) => $this->logExchange($a), 'add'],

            /* ---------- Clients ---------- */
            'add_lead' => ['Add a lead (a business to win as a client).', $obj($this->leadProps(), ['company_name']), fn ($a) => $this->saveLead(new Lead, $a), 'add'],

            'update_lead' => ['Change a lead: its step (status), priority, follow-up date, contact details, notes. To record a call or message, use log_exchange.', $obj(['id' => $int] + $this->leadProps(), ['id']),
                fn ($a) => $this->saveLead(Lead::findOrFail($this->check($a, ['id' => 'required|integer'])['id']), $a), 'change'],

            'whatsapp_status' => ['The WhatsApp prospection line: whether the owner’s phone is linked, messages waiting to be sent, each sector’s first message, whether AI drafting is on, the latest WhatsApp conversations with who answers each (the assistant, the assistant waiting on the owner, or the owner; read one with get type lead, its journal), and the leads still to contact (phone number, step "not_touched" or "analyzed").', $obj([]), fn () => $this->whatsappStatus(), 'read'],

            'send_whatsapp' => ['Send a WhatsApp message to a lead from the owner’s number. It is queued behind any other message, 40 to 90 seconds apart (WhatsApp blocks numbers that write to many strangers at once), then written in the lead’s journal, the lead moves to "Message envoyé" and gets a follow-up 3 days later. Write it in French, short, no emoji, ending with a question; without text the lead’s sector message is used. Replies arrive in the journal by themselves.', $obj([
                'lead_id' => $int, 'text' => $str + ['description' => '{entreprise} is replaced by the lead’s name'],
            ], ['lead_id']), fn ($a) => $this->sendWhatsapp($a), 'add'],

            'update_whatsapp_assistant' => ['Set up the WhatsApp assistant, which carries on conversations in the owner’s name during its hours (Cameroon time) with Facebook ad contacts and leads first written to with the gentle opener, asks the owner on their personal number when it lacks something, and labels leads for follow-up. With lead_id, switch it on or off for that lead only (never for European numbers). Without lead_id, change the general settings; whatsapp_status shows them.', $obj([
                'lead_id' => $int, 'on' => $bool + ['description' => 'With lead_id: answer this lead or not. Without: automatic answers as a whole'],
                'ads' => $bool + ['description' => 'Answer new Facebook ad contacts (they become leads either way)'],
                'others' => $bool + ['description' => 'Answer other new people who write on their own (site button, shared number), except people the owner already wrote to from this number and groups'],
                'follow_ups' => $bool + ['description' => 'Write again to leads who stop answering the assistant: once the same day, once more days later'],
                'follow_up_hours' => ['type' => 'integer', 'enum' => Assistant::FOLLOW_UP_HOURS, 'description' => 'Hours of silence before the same-day follow-up'],
                'follow_up_days' => ['type' => 'integer', 'enum' => Assistant::FOLLOW_UP_DAYS, 'description' => 'Days before the last follow-up'],
                'opens' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 23, 'description' => 'Hour it starts answering, Cameroon time; the number shows online during its hours'],
                'closes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 24, 'description' => 'Hour it stops, after opens'],
                'owner_phone' => $str + ['description' => 'The owner’s personal number, where the assistant asks its questions; not the linked one'],
                'opener' => $strOrNull + ['description' => 'The gentle first message, one WhatsApp message per line; {entreprise} becomes the lead’s name; null brings back the default'],
                'notes' => $strOrNull + ['description' => 'Facts and instructions it must know, in French; they come before its own rules. Replaces the existing ones'],
                'labels' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The labels it may put on leads, replacing the list; empty: it puts none'],
            ]), fn ($a) => $this->updateWhatsappAssistant($a), 'change'],

            'answer_whatsapp_assistant' => ['Answer the WhatsApp assistant’s question about a lead (whatsapp_status → assistant.waiting_on_owner), or give it any information about that lead, as the owner does by WhatsApp with « #id … ». It notes it in the conversation and uses it to write to the lead. « stop » takes the conversation back for the owner.', $obj([
                'lead_id' => $int, 'text' => $str + ['description' => 'The answer, in French'],
            ], ['lead_id', 'text']), fn ($a) => $this->answerWhatsappAssistant($a), 'change'],
            'start_whatsapp_conversation' => ['Have the WhatsApp assistant open a conversation with a lead who has not been written to: it sends the gentle first message (queued like any message), then carries the conversation to the offer like a salesperson, with arguments for the lead’s sector, and follows up if nobody answers. Not for European numbers.', $obj([
                'lead_id' => $int,
            ], ['lead_id']), fn ($a) => $this->startWhatsappConversation($a), 'add'],

            'update_whatsapp_template' => ['Change the first WhatsApp message of a sector, used when no text is given. An empty text brings back the default.', $obj([
                'category' => $enum(array_keys(Prospection::DEFAULTS)), 'text' => $str + ['description' => '{entreprise} is replaced by the lead’s name'],
            ], ['category', 'text']), fn ($a) => $this->updateWhatsappTemplate($a), 'change'],

            'update_quote' => ['Change a quote request: its status and your private notes.', $obj([
                'id' => $int, 'status' => $enum(array_keys(Quote::STATUSES)), 'admin_notes' => $strOrNull,
            ], ['id']), fn ($a) => $this->updateQuote($a), 'change'],

            'update_message' => ['Mark a contact-form message new, read or answered (repondu).', $obj([
                'id' => $int, 'status' => $enum(['nouveau', 'lu', 'repondu']),
            ], ['id', 'status']), fn ($a) => $this->updateMessage($a), 'change'],

            /* ---------- Money ---------- */
            'add_expense' => ['Record money spent once. For a cost that repeats (daily Facebook ads, monthly hosting) use add_recurring_expense.', $obj([
                'label' => $str, 'amount' => $num, 'category' => $enum(array_keys(Expense::CATEGORIES)),
                'spent_on' => $date + ['description' => 'Default today'], 'project_id' => $int, 'note' => $str,
            ], ['label', 'amount', 'category']), fn ($a) => $this->addExpense($a), 'add'],

            'update_expense' => ['Change an expense.', $obj([
                'id' => $int, 'label' => $str, 'amount' => $num, 'category' => $enum(array_keys(Expense::CATEGORIES)),
                'spent_on' => $date, 'project_id' => ['type' => ['integer', 'null']], 'note' => $strOrNull,
            ], ['id']), fn ($a) => $this->updateExpense($a), 'change'],

            'add_recurring_expense' => ['Start a cost that counts itself every day, week, month or year, such as daily Facebook ads. Days already past since starts_on are counted at once.', $obj([
                'label' => $str, 'amount' => $num, 'category' => $enum(array_keys(Expense::CATEGORIES)),
                'frequency' => $enum(array_keys(RecurringExpense::FREQUENCIES), 'jour = daily, semaine = weekly, mois = monthly, an = yearly'),
                'starts_on' => $date + ['description' => 'Default today; at most a year back'], 'ends_on' => $date,
            ], ['label', 'amount', 'category', 'frequency']), fn ($a) => $this->addRecurring($a), 'add'],

            'update_recurring_expense' => ['Pause (active: false) or resume (active: true) a recurring cost. Resuming never counts the paused days.', $obj([
                'id' => $int, 'active' => $bool,
            ], ['id', 'active']), fn ($a) => $this->updateRecurring($a), 'change'],

            'set_currency' => ['Set the currency every amount is shown in.', $obj([
                'currency' => $enum(AccountingController::CURRENCIES),
            ], ['currency']), fn ($a) => $this->setCurrency($a), 'change'],

            /* ---------- Portfolio on fobs.dev ---------- */
            'add_portfolio_item' => ['Add a project to the portfolio on fobs.dev. Images are downloaded from https URLs.', $obj($portfolioProps + [
                'main_image_url' => $str + ['description' => 'https URL of the cover image (JPEG, PNG, GIF or WebP, at most 2 MB)'],
                'gallery_image_urls' => $urls,
            ], ['title', 'category', 'description', 'main_image_url']), fn ($a) => $this->addPortfolio($a), 'add'],

            'update_portfolio_item' => ['Change a portfolio item. To reorder or remove gallery images, send gallery: the image paths to keep, in order (as listed by get); the ones left out are deleted.', $obj(['id' => $int] + $portfolioProps + [
                'main_image_url' => $str + ['description' => 'https URL of a new cover image'],
                'add_gallery_image_urls' => $urls,
                'gallery' => ['type' => 'array', 'items' => $str],
            ], ['id']), fn ($a) => $this->updatePortfolio($a), 'change'],

            /* ---------- Other ---------- */
            'send_test_notification' => ['Send a test push notification to the owner’s registered devices.', $obj([]), fn () => $this->testNotification(), 'add'],

            'delete' => ['Delete a record for good. Deleting a project also deletes its payments, sprints, tasks and journal; deleting a sprint puts its tasks back in the backlog; deleting a lead or quote deletes its tasks and journal. type unimportant_messages (no id) empties the “other” messages tab. Confirm with the owner first.', $obj([
                'type' => $enum([...array_keys(self::TYPES), 'unimportant_messages']), 'id' => $int,
            ], ['type']), fn ($a) => $this->delete($a), 'delete'],
        ];
    }

    private function leadProps(): array
    {
        $s = ['type' => 'string'];
        $n = ['type' => ['string', 'null']];

        return [
            'company_name' => $s,
            'category' => ['type' => 'string', 'enum' => array_keys(Lead::getCategories())],
            'description' => $n,
            'status' => ['type' => 'string', 'enum' => array_keys(Lead::getStatuses())],
            'priority' => ['type' => 'string', 'enum' => array_keys(Lead::getPriorities())],
            'contact_person' => $n, 'contact_email' => $n, 'contact_phone' => $n,
            'website_url' => $n, 'maps_link' => $n + ['description' => 'Google Maps link'],
            'estimated_value' => ['type' => ['number', 'null'], 'minimum' => 0],
            'next_follow_up_date' => $n + ['description' => 'YYYY-MM-DD or null'],
            'notes' => $n + ['description' => 'Private notes (replaces the existing ones)'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Follow-up labels, replacing the existing ones; the usual ones are in whatsapp_status → assistant.labels'],
        ];
    }

    /* ---------- Read ---------- */

    private function today(): array
    {
        RecurringExpense::catchUp();
        $week = today()->addDays(7);
        [$from, $to] = [today()->startOfMonth(), today()->endOfMonth()];

        return [
            'date' => today()->toDateString(),
            'currency' => Setting::get('currency', 'FCFA'),
            'tasks_due' => Task::open()->whereNotNull('due_on')->whereDate('due_on', '<=', $week)->with('subject')->orderBy('due_on')->get()->map(fn ($t) => $this->task($t)),
            'tasks_without_date' => Task::open()->whereNull('due_on')->count(),
            'lead_follow_ups' => Lead::whereNotNull('next_follow_up_date')->whereDate('next_follow_up_date', '<=', $week)->orderBy('next_follow_up_date')->get()->map(fn ($l) => $this->lead($l)),
            'new_quote_requests' => Quote::where('status', 'nouveau')->latest()->take(10)->get()->map(fn ($q) => $this->quote($q)),
            'unread_messages' => Contact::important()->where('status', 'nouveau')->latest()->take(10)->get()->map(fn ($c) => $this->message($c)),
            'deliveries_next_14_days' => Project::where('status', 'en_cours')->whereNotNull('due_on')->whereDate('due_on', '<=', today()->addDays(14))->withSum('payments', 'amount')->orderBy('due_on')->get()->map(fn ($p) => $this->project($p)),
            'this_month' => [
                'income' => (float) Payment::whereBetween('paid_on', [$from, $to])->sum('amount'),
                'spent' => (float) Expense::whereBetween('spent_on', [$from, $to])->sum('amount'),
            ],
        ];
    }

    private function tasksByProject(): array
    {
        $open = Task::open()->with('subject')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get();

        return ['groups' => TaskController::byProject($open)->map(fn ($g) => array_filter([
            'about' => $g['key'] ?: null, 'title' => $g['title'], 'kind' => $g['kind'], 'delivery' => $g['due']?->toDateString(),
            'done' => $g['doneCount'], 'total' => $g['total'], 'open_tasks' => $g['open']->map(fn ($t) => $this->task($t))->all(),
        ], fn ($v) => $v !== null))->all()];
    }

    private function listTasks(array $a): array
    {
        $a = $this->check($a, ['status' => ['nullable', Rule::in(['open', 'done', 'all', ...array_keys(Task::STATUSES)])], 'about' => ['nullable', 'regex:/^((lead|quote|project):\d+|none)$/'], 'sprint' => ['nullable', 'regex:/^(\d+|backlog)$/'], 'limit' => 'nullable|integer|min:1|max:200']);
        $q = Task::with('subject', 'sprint');
        match ($status = $a['status'] ?? 'open') {
            'open' => $q->open()->orderByRaw('due_on is null')->orderBy('due_on'),
            'done' => $q->whereNotNull('done_at')->latest('done_at'),
            'all' => $q->orderByRaw('done_at is not null')->orderByRaw('due_on is null')->orderBy('due_on'),
            default => $q->where('status', $status)->orderByRaw('due_on is null')->orderBy('due_on'),
        };
        if (isset($a['sprint'])) {
            $a['sprint'] === 'backlog' ? $q->whereNull('sprint_id') : $q->where('sprint_id', $a['sprint']);
        }
        if (($a['about'] ?? null) === 'none') {
            $q->whereNull('subject_type');
        } elseif (! empty($a['about'])) {
            [$type, $id] = explode(':', $a['about']);
            $q->where('subject_type', $type)->where('subject_id', $id);
        }

        return ['tasks' => $q->take($a['limit'] ?? 50)->get()->map(fn ($t) => $this->task($t))];
    }

    private function listProjects(array $a): array
    {
        $a = $this->check($a, ['status' => ['nullable', Rule::in([...array_keys(Project::STATUSES), 'all'])]]);
        $status = $a['status'] ?? 'en_cours';

        return ['projects' => Project::withSum('payments', 'amount')->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest()->get()->map(fn ($p) => $this->project($p))];
    }

    private function listLeads(array $a): array
    {
        $a = $this->check($a, [
            'query' => 'nullable|string|max:255', 'status' => ['nullable', Rule::in(array_keys(Lead::getStatuses()))],
            'priority' => ['nullable', Rule::in(array_keys(Lead::getPriorities()))], 'category' => ['nullable', Rule::in(array_keys(Lead::getCategories()))],
            'follow_up_due' => 'nullable|boolean', 'tag' => 'nullable|string|max:40', 'limit' => 'nullable|integer|min:1|max:200',
        ]);
        $q = Lead::query()->latest('updated_at')->when($a['tag'] ?? null, fn ($q, $tag) => $q->whereJsonContains('tags', $tag));
        if (! empty($a['query'])) {
            $term = '%'.$a['query'].'%';
            $q->where(fn ($w) => $w->where('company_name', 'like', $term)->orWhere('contact_person', 'like', $term)->orWhere('contact_email', 'like', $term)->orWhere('contact_phone', 'like', $term));
        }
        foreach (['status', 'priority', 'category'] as $field) {
            $q->when($a[$field] ?? null, fn ($q, $v) => $q->where($field, $v));
        }
        $q->when($a['follow_up_due'] ?? false, fn ($q) => $q->whereNotNull('next_follow_up_date')->whereDate('next_follow_up_date', '<=', today()));

        return ['leads' => $q->take($a['limit'] ?? 30)->get()->map(fn ($l) => $this->lead($l, true))];
    }

    private function listQuotes(array $a): array
    {
        $a = $this->check($a, ['status' => ['nullable', Rule::in(array_keys(Quote::STATUSES))], 'query' => 'nullable|string|max:255', 'limit' => 'nullable|integer|min:1|max:100']);
        $q = Quote::latest()->when($a['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
        if (! empty($a['query'])) {
            $term = '%'.$a['query'].'%';
            $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('company', 'like', $term));
        }

        return ['quotes' => $q->take($a['limit'] ?? 30)->get()->map(fn ($x) => $this->quote($x))];
    }

    private function listMessages(array $a): array
    {
        $a = $this->check($a, ['tab' => 'nullable|in:important,other', 'status' => 'nullable|in:nouveau,lu,repondu', 'query' => 'nullable|string|max:255', 'limit' => 'nullable|integer|min:1|max:100']);
        $q = (($a['tab'] ?? 'important') === 'other' ? Contact::other() : Contact::important())->latest()
            ->when($a['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
        if (! empty($a['query'])) {
            $term = '%'.$a['query'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('subject', 'like', $term)->orWhere('message', 'like', $term));
        }

        return ['messages' => $q->take($a['limit'] ?? 30)->get()->map(fn ($c) => $this->message($c))];
    }

    private function moneySummary(array $a): array
    {
        $v = $this->check($a, ['month' => 'nullable|date_format:Y-m']);
        RecurringExpense::catchUp();
        $month = isset($v['month']) ? Carbon::createFromFormat('!Y-m', $v['month']) : today()->startOfMonth();
        $range = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $expenses = Expense::whereBetween('spent_on', $range)->orderBy('spent_on')->get();
        $payments = Payment::whereBetween('paid_on', $range)->with('project')->orderBy('paid_on')->get();
        $income = (float) $payments->sum('amount');

        return [
            'month' => $month->format('Y-m'),
            'currency' => Setting::get('currency', 'FCFA'),
            'income' => $income,
            'spent' => (float) $expenses->sum('amount'),
            'result' => $income - (float) $expenses->sum('amount'),
            'spent_by_category' => $expenses->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'))->sortDesc(),
            'payments' => $payments->map(fn ($p) => $this->payment($p)),
            'expenses' => $expenses->map(fn ($e) => $this->expense($e)),
            'still_to_receive_all_projects' => Project::where('status', '!=', 'annule')->withSum('payments', 'amount')->get()->sum('balance'),
            'recurring_costs' => RecurringExpense::orderByDesc('active')->get()->map(fn ($r) => [
                'id' => $r->id, 'label' => $r->label, 'amount' => (float) $r->amount, 'category' => $r->category, 'frequency' => $r->frequency,
                'active' => (bool) $r->active, 'next_on' => $r->next_on?->toDateString(), 'ends_on' => $r->ends_on?->toDateString(),
            ]),
        ];
    }

    private function listPortfolio(): array
    {
        return ['portfolio' => PortfolioItem::ordered()->get()->map(fn ($p) => [
            'id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'category' => $p->category, 'client' => $p->client,
            'active' => (bool) $p->is_active, 'order' => $p->order, 'page' => url('/portfolio/'.$p->slug), 'gallery_images' => count($p->gallery_images ?? []),
        ])];
    }

    private function get(array $a): array
    {
        $a = $this->check($a, ['type' => ['required', Rule::in(array_keys(self::TYPES))], 'id' => 'required|integer']);
        $m = self::TYPES[$a['type']]::findOrFail($a['id']);
        $work = fn (Model $s) => [
            'journal' => $s->activities->map(fn ($x) => $this->journal($x)),
            'tasks' => $s->tasks()->with('subject')->orderByRaw('done_at is not null')->orderBy('due_on')->get()->map(fn ($t) => $this->task($t)),
        ];

        return [$a['type'] => match ($a['type']) {
            'task' => $this->task($m->load('subject', 'sprint'), true),
            'sprint' => $this->sprint($m) + ['tasks' => $m->tasks()->with('subject', 'sprint')->get()->map(fn ($t) => $this->task($t))],
            'lead' => $this->lead($m, true) + ['maps_link' => $m->maps_link, 'estimated_value' => (float) $m->estimated_value] + $work($m)
                + ['projects' => $m->projects()->withSum('payments', 'amount')->get()->map(fn ($p) => $this->project($p))],
            'project' => $this->project($m->loadSum('payments', 'amount')) + [
                'client_email' => $m->client_email, 'client_phone' => $m->client_phone, 'starts_on' => $m->starts_on?->toDateString(), 'notes' => $m->notes,
                'from' => array_values(array_filter([$m->lead_id ? "lead:{$m->lead_id}" : null, $m->quote_id ? "quote:{$m->quote_id}" : null])),
                'payments' => $m->payments->map(fn ($p) => $this->payment($p)), 'expenses' => $m->expenses->map(fn ($e) => $this->expense($e)),
            ] + $work($m),
            'quote' => ['about' => "quote:{$m->id}"] + $m->toArray() + $work($m),
            'message' => tap($m)->markAsRead()->fresh()->toArray(),
            'journal_entry' => $this->journal($m) + ['about' => "{$m->subject_type}:{$m->subject_id}"],
            'payment' => $this->payment($m),
            'expense' => $this->expense($m),
            'portfolio_item' => $m->toArray() + ['page' => url('/portfolio/'.$m->slug)],
            default => $m->toArray(),
        }];
    }

    /* ---------- Tasks and projects ---------- */

    private function addTask(array $a): array
    {
        $v = $this->check($a, Task::rules() + ['about' => 'nullable|string']);
        $task = Task::create(['source' => 'ia'] + collect($v)->except('about')->all() + $this->subjectFields($v['about'] ?? null));

        return ['added' => $this->task($task->fresh(['subject', 'sprint']), true)];
    }

    private function updateTask(array $a): array
    {
        $v = $this->check($a, ['id' => 'required|integer', 'about' => 'sometimes|nullable|string', 'done' => 'sometimes|boolean'] + Task::rules(false));
        $task = Task::findOrFail($v['id']);
        $fields = collect($v)->except(['id', 'about', 'done'])->all();
        if (array_key_exists('about', $v)) {
            $fields += $this->subjectFields($v['about']);
        }
        if (array_key_exists('done', $v) && ! isset($fields['status'])) {
            $fields['status'] = $v['done'] ? 'fait' : 'a_faire';
        }
        $task->update($fields);

        return ['updated' => $this->task($task->fresh(['subject', 'sprint']), true)];
    }

    private function listSprints(array $a): array
    {
        $project = Project::findOrFail($this->check($a, ['project_id' => 'required|integer'])['project_id']);
        $current = $project->currentSprint();

        return ['project' => "project:{$project->id} {$project->title}", 'sprints' => $project->sprints()->withCount(['tasks', 'tasks as open_count' => fn ($q) => $q->open()])->get()
            ->map(fn ($s) => $this->sprint($s) + ['current' => $s->is($current), 'tasks' => $s->tasks_count, 'open_tasks' => $s->open_count]),
            'backlog_open_tasks' => $project->tasks()->open()->whereNull('sprint_id')->count()];
    }

    private function addSprint(array $a): array
    {
        $project = Project::findOrFail($this->check($a, ['project_id' => 'required|integer'])['project_id']);
        $a += ['name' => Sprint::nextName($project), 'starts_on' => today()->toDateString()];
        $a += ['ends_on' => Carbon::parse($a['starts_on'])->addDays(13)->toDateString()];
        $sprint = $project->sprints()->create($this->check($a, Sprint::rules()));

        return ['added' => $this->sprint($sprint)];
    }

    private function updateSprint(array $a): array
    {
        $sprint = Sprint::findOrFail($this->check($a, ['id' => 'required|integer'])['id']);
        $v = $this->check($a, $this->partial(Sprint::rules()) + ['close' => 'sometimes|boolean', 'move_to' => ['nullable', 'integer', Rule::exists('sprints', 'id')->where('project_id', $sprint->project_id)->whereNull('closed_at')]]);
        $sprint->update(collect($v)->only(['name', 'goal', 'starts_on', 'ends_on'])->all());
        $moved = null;
        if (($v['close'] ?? false) && ! $sprint->closed_at) {
            $moved = $sprint->close(isset($v['move_to']) && (int) $v['move_to'] !== $sprint->id ? Sprint::find($v['move_to']) : null);
        }

        return ['updated' => $this->sprint($sprint->fresh())] + ($moved !== null ? ['unfinished_tasks_moved' => $moved] : []);
    }

    private function addProject(array $a): array
    {
        $ids = $this->check($a, ['lead_id' => 'nullable|integer|exists:leads,id', 'quote_id' => 'nullable|integer|exists:quotes,id']);
        $draft = Project::draft(Lead::find($ids['lead_id'] ?? null), Quote::find($ids['quote_id'] ?? null));
        $data = $this->check(array_merge(array_filter($draft->getAttributes(), fn ($v) => $v !== null), $a), Project::rules());
        $data['amount'] ??= 0;
        $project = Project::create($data);
        $project->advanceOrigin();

        return ['added' => $this->project($project->loadSum('payments', 'amount'))];
    }

    private function updateProject(array $a): array
    {
        $project = Project::findOrFail($this->check($a, ['id' => 'required|integer'])['id']);
        $data = $this->check($a, $this->partial(Project::rules()));
        if (array_key_exists('amount', $data)) {
            $data['amount'] ??= 0;
        }
        $project->update($data);
        $project->advanceOrigin();

        return ['updated' => $this->project($project->loadSum('payments', 'amount'))];
    }

    private function addPayment(array $a): array
    {
        $a += ['paid_on' => today()->toDateString()];
        $project = Project::findOrFail($this->check($a, ['project_id' => 'required|integer'])['project_id']);
        $payment = $project->payments()->create($this->check($a, Payment::rules()));

        return ['added' => $this->payment($payment) + ['project_balance' => (float) $project->fresh()->balance]];
    }

    private function logExchange(array $a): array
    {
        $v = $this->check($a, [
            'about' => 'required|string', 'type' => ['required', Rule::in(array_keys(Activity::TYPES))], 'body' => 'nullable|string|max:5000',
            'happened_on' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'follow_up_on' => 'nullable|date_format:Y-m-d|after_or_equal:today',
        ]);
        $activity = Activity::record($this->subject($v['about']), $v['type'], $v['body'] ?? null, $v['happened_on'] ?? today()->toDateString(), $v['follow_up_on'] ?? null, 'ia');

        return ['recorded' => $this->journal($activity) + ['about' => $v['about'], 'next_follow_up' => $v['follow_up_on'] ?? null]];
    }

    /* ---------- Clients ---------- */

    private function saveLead(Lead $lead, array $a): array
    {
        $creating = ! $lead->exists;
        $data = $this->check($a, [
            'company_name' => ($creating ? 'required' : 'sometimes|required').'|string|max:255',
            'category' => ['sometimes', Rule::in(array_keys(Lead::getCategories()))],
            'description' => 'sometimes|nullable|string|max:5000',
            'status' => ['sometimes', Rule::in(array_keys(Lead::getStatuses()))],
            'priority' => ['sometimes', Rule::in(array_keys(Lead::getPriorities()))],
            'contact_person' => 'sometimes|nullable|string|max:255',
            'contact_email' => 'sometimes|nullable|email|max:255',
            'contact_phone' => 'sometimes|nullable|string|max:50',
            'website_url' => 'sometimes|nullable|url|max:255',
            'maps_link' => ['sometimes', 'nullable', 'url', 'max:255', Rule::unique('leads', 'maps_link')->ignore($lead->id)],
            'estimated_value' => 'sometimes|nullable|numeric|min:0',
            'next_follow_up_date' => 'sometimes|nullable|date_format:Y-m-d',
            'notes' => 'sometimes|nullable|string|max:10000',
            'tags' => 'sometimes|nullable|array|max:30', 'tags.*' => 'string|max:40',
        ]);
        if (array_key_exists('tags', $data)) {
            $data['tags'] = Assistant::cleanTags($data['tags'] ?? []) ?: null;
        }

        if ($creating) {
            $data += ['category' => 'other', 'status' => Lead::STATUS_NOT_TOUCHED, 'priority' => 'medium'];
        } elseif (isset($data['status']) && $data['status'] !== $lead->status) {
            $data['last_contact_date'] = today(); // as the step buttons in the admin do
        }
        $data['description'] = ($data['description'] ?? $lead->description) ?? '';
        $lead->fill($data)->save();

        return [$creating ? 'added' : 'updated' => $this->lead($lead->fresh(), true)];
    }

    private function whatsappStatus(): array
    {
        $status = WhatsApp::status(true);
        $pending = Prospection::pending();

        return [
            'phone' => $status['state'] === 'open' ? 'linked' : ($status['error'] ?? 'not linked: the owner links it on the Prospection WhatsApp page'),
            'queued' => $pending['count'], 'last_queued_leaves_at' => $pending['until']?->toIso8601String(),
            'ai_drafting' => Prospection::aiAvailable(),
            'assistant' => $this->assistantSettings() + [
                'answering' => Lead::where('assistant', true)->count(),
                'waiting_on_owner' => Lead::whereNotNull('assistant_question')->get()->map(fn (Lead $l) => ['lead' => "lead:{$l->id}", 'name' => $l->company_name, 'question' => $l->assistant_question])->values()],
            'conversations' => Lead::inConversation()->take(30)->get()->map(fn (Lead $l) => ['lead' => "lead:{$l->id}", 'name' => $l->company_name,
                'answered_by' => $l->assistant_question ? 'assistant, with a question for the owner' : ($l->assistant ? 'assistant' : 'owner'), 'last_message_at' => Carbon::parse($l->last_at)->toIso8601String()]),
            'sector_messages' => collect(Prospection::DEFAULTS)->keys()->mapWithKeys(fn ($c) => [$c => Prospection::template($c)]),
            'to_contact' => Lead::whereNotNull('contact_phone')->whereIn('status', [Lead::STATUS_NOT_TOUCHED, Lead::STATUS_ANALYZED])->latest()->take(100)->get()
                ->filter(fn (Lead $l) => WhatsApp::number($l->contact_phone))->map(fn (Lead $l) => $this->lead($l, true))->values(),
        ];
    }

    private function sendWhatsapp(array $a): array
    {
        $a = $this->check($a, ['lead_id' => 'required|integer|exists:leads,id', 'text' => 'nullable|string|max:4000']);
        $lead = Lead::findOrFail($a['lead_id']);
        if (! WhatsApp::number($lead->contact_phone)) {
            throw ValidationException::withMessages(['lead_id' => 'This lead has no valid phone number.']);
        }
        if (WhatsApp::status(true)['state'] !== 'open') {
            throw ValidationException::withMessages(['lead_id' => 'The owner’s phone is not linked: ask them to link it on the Prospection WhatsApp page.']);
        }
        if (WhatsApp::withoutAccount([WhatsApp::number($lead->contact_phone)])) {
            throw ValidationException::withMessages(['lead_id' => 'This lead’s number has no WhatsApp account: check it on the lead before writing.']);
        }
        $at = Prospection::queue([$lead], $a['text'] ?? null);

        return ['queued' => true, 'leaves_at' => $at->toIso8601String(), 'lead' => "lead:{$lead->id}"];
    }

    private function updateWhatsappAssistant(array $a): array
    {
        $a = $this->check($a, ['lead_id' => 'nullable|integer|exists:leads,id', 'on' => 'nullable|boolean', 'ads' => 'nullable|boolean', 'others' => 'nullable|boolean',
            'follow_ups' => 'nullable|boolean', 'follow_up_hours' => ['nullable', Rule::in(Assistant::FOLLOW_UP_HOURS)], 'follow_up_days' => ['nullable', Rule::in(Assistant::FOLLOW_UP_DAYS)],
            'opens' => 'nullable|integer|min:0|max:23', 'closes' => 'nullable|integer|min:1|max:24', 'owner_phone' => 'nullable|string|max:30',
            'opener' => 'nullable|string|max:1000', 'notes' => 'nullable|string|max:3000', 'labels' => 'nullable|array|max:30', 'labels.*' => 'string|max:40']);
        if (! empty($a['lead_id'])) {
            $lead = Lead::findOrFail($a['lead_id']);
            if (! array_key_exists('on', $a)) {
                throw ValidationException::withMessages(['on' => 'Say on true or false for this lead.']);
            }
            if ($a['on'] && ! Assistant::allowed($lead->contact_phone)) {
                throw ValidationException::withMessages(['lead_id' => 'The assistant does not talk to European numbers (the law there says people must be told it is an AI): the owner answers them.']);
            }
            $a['on'] ? $lead->update(['assistant' => true, 'assistant_question' => null, 'assistant_question_id' => null]) : Assistant::pause($lead, 'mis en pause depuis l’accès IA.');

            return ['lead' => "lead:{$lead->id}", 'assistant' => (bool) $a['on']];
        }
        if (array_key_exists('owner_phone', $a)) {
            $owner = filled($a['owner_phone']) ? (WhatsApp::number($a['owner_phone']) ?? throw ValidationException::withMessages(['owner_phone' => 'Not a phone number.'])) : null;
            if ($owner && WhatsApp::samePhone($owner, WhatsApp::status()['number'] ?? null)) {
                throw ValidationException::withMessages(['owner_phone' => 'That is the linked number: give the owner’s personal one.']);
            }
            Setting::put('assistant.owner_phone', $owner);
        }
        if (array_key_exists('opener', $a)) {
            $opener = trim((string) $a['opener']);
            Setting::put('assistant.opener', $opener === '' || $opener === Assistant::OPENER ? null : $opener);
        }
        if (isset($a['opens']) || isset($a['closes'])) {
            [$opens, $closes] = [$a['opens'] ?? Assistant::hours()[0], $a['closes'] ?? Assistant::hours()[1]];
            if ($closes <= $opens) {
                throw ValidationException::withMessages(['closes' => 'The closing hour must come after the opening hour.']);
            }
            Setting::put('assistant.opens', $opens == Assistant::OPENS ? null : (string) $opens);
            Setting::put('assistant.closes', $closes == Assistant::CLOSES ? null : (string) $closes);
        }
        if (isset($a['ads'])) {
            Setting::put('assistant.ads', $a['ads'] ? null : '0');
        }
        if (isset($a['others'])) {
            Setting::put('assistant.others', $a['others'] ? null : '0');
        }
        if (isset($a['follow_ups'])) {
            Setting::put('assistant.followups', $a['follow_ups'] ? null : '0');
        }
        if (isset($a['follow_up_hours'])) {
            Setting::put('assistant.followup_hours', $a['follow_up_hours'] == 4 ? null : (string) $a['follow_up_hours']);
        }
        if (isset($a['follow_up_days'])) {
            Setting::put('assistant.followup_days', $a['follow_up_days'] == 3 ? null : (string) $a['follow_up_days']);
        }
        if (array_key_exists('notes', $a)) {
            Setting::put('assistant.notes', trim((string) $a['notes']) ?: null);
        }
        if (array_key_exists('labels', $a)) {
            $labels = Assistant::cleanTags($a['labels'] ?? []);
            Setting::put('assistant.tags', $labels === Assistant::TAGS ? null : implode("\n", $labels));
        }
        if (array_key_exists('on', $a)) {
            if ($a['on'] && (! Assistant::ownerPhone() || ! Prospection::aiAvailable())) {
                throw ValidationException::withMessages(['on' => 'It needs the owner’s personal number and the Gemini key first.']);
            }
            Setting::put('assistant.enabled', $a['on'] ? '1' : null);
        }
        Assistant::presence(true);

        return $this->assistantSettings();
    }

    private function assistantSettings(): array
    {
        [$opens, $closes] = Assistant::hours();

        return ['on' => Assistant::enabled(), 'answers_ad_contacts' => Assistant::forAds(), 'answers_other_new_contacts' => Assistant::forOthers(), 'hours' => "from $opens:00 to $closes:00 Cameroon time",
            'follow_ups' => ($f = Assistant::followUps()) ? "{$f[0]} hours after its last unanswered message, then {$f[1]} days later" : 'off',
            'owner_phone' => Assistant::ownerPhone(), 'opener' => Assistant::opener(), 'notes' => Assistant::notes(), 'labels' => Assistant::tags()];
    }

    private function answerWhatsappAssistant(array $a): array
    {
        $a = $this->check($a, ['lead_id' => 'required|integer|exists:leads,id', 'text' => 'required|string|max:2000']);

        return ['lead' => "lead:{$a['lead_id']}", 'result' => Assistant::answer(Lead::findOrFail($a['lead_id']), trim($a['text']))];
    }

    private function startWhatsappConversation(array $a): array
    {
        $a = $this->check($a, ['lead_id' => 'required|integer|exists:leads,id']);
        $lead = Lead::findOrFail($a['lead_id']);
        if (! WhatsApp::number($lead->contact_phone)) {
            throw ValidationException::withMessages(['lead_id' => 'This lead has no usable phone number.']);
        }
        try {
            $at = Assistant::start($lead);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['lead_id' => $e->getMessage()]);
        }

        return ['lead' => "lead:{$lead->id}", 'first_message' => Assistant::opener(), 'leaves_at' => $at->timezone(Assistant::TIMEZONE)->format('Y-m-d H:i')];
    }

    private function updateWhatsappTemplate(array $a): array
    {
        $a = $this->check($a, ['category' => ['required', Rule::in(array_keys(Prospection::DEFAULTS))], 'text' => 'present|nullable|string|max:2000']);
        Prospection::saveTemplate($a['category'], $a['text']);

        return ['category' => $a['category'], 'text' => Prospection::template($a['category'])];
    }

    private function updateQuote(array $a): array
    {
        $v = $this->check($a, ['id' => 'required|integer', 'status' => ['sometimes', Rule::in(array_keys(Quote::STATUSES))], 'admin_notes' => 'sometimes|nullable|string|max:10000']);
        $quote = Quote::findOrFail($v['id']);
        $quote->update(collect($v)->except('id')->all());

        return ['updated' => $this->quote($quote) + ['admin_notes' => $quote->admin_notes]];
    }

    private function updateMessage(array $a): array
    {
        $v = $this->check($a, ['id' => 'required|integer', 'status' => 'required|in:nouveau,lu,repondu']);
        $message = Contact::findOrFail($v['id']);
        $message->update(['status' => $v['status'], 'read_at' => $v['status'] === 'nouveau' ? null : ($message->read_at ?? now())]);

        return ['updated' => $this->message($message)];
    }

    /* ---------- Money ---------- */

    private function addExpense(array $a): array
    {
        $expense = Expense::create($this->check($a + ['spent_on' => today()->toDateString()], Expense::rules()));

        return ['added' => $this->expense($expense)];
    }

    private function updateExpense(array $a): array
    {
        $expense = Expense::findOrFail($this->check($a, ['id' => 'required|integer'])['id']);
        $expense->update($this->check($a, $this->partial(Expense::rules())));

        return ['updated' => $this->expense($expense)];
    }

    private function addRecurring(array $a): array
    {
        $r = RecurringExpense::start($this->check($a + ['starts_on' => today()->toDateString()], RecurringExpense::rules()));

        return ['added' => ['id' => $r->id, 'label' => $r->label, 'amount' => (float) $r->amount, 'frequency' => $r->frequency, 'next_on' => $r->next_on?->toDateString(),
            'counted_so_far' => (float) $r->expenses()->sum('amount')]];
    }

    private function updateRecurring(array $a): array
    {
        $v = $this->check($a, ['id' => 'required|integer', 'active' => 'required|boolean']);
        $r = RecurringExpense::findOrFail($v['id']);
        if ((bool) $r->active !== (bool) $v['active']) {
            $r->setActive((bool) $v['active']);
        }

        return ['updated' => ['id' => $r->id, 'label' => $r->label, 'active' => (bool) $r->active, 'next_on' => $r->next_on?->toDateString()]];
    }

    private function setCurrency(array $a): array
    {
        Setting::put('currency', $this->check($a, ['currency' => ['required', Rule::in(AccountingController::CURRENCIES)]])['currency']);

        return ['currency' => Setting::get('currency')];
    }

    /* ---------- Portfolio ---------- */

    private function portfolioRules(?PortfolioItem $item): array
    {
        $rules = [
            'title' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('portfolio_items', 'slug')->ignore($item?->id)],
            'category' => 'required|string|max:255',
            'client' => 'nullable|string|max:255',
            'project_date' => 'nullable|string|max:255',
            'project_url_external' => 'nullable|url|max:255',
            'project_url_external_text' => 'nullable|string|max:255',
            'description' => 'required|string|max:5000',
            'overview' => 'nullable|string|max:20000',
            'overview_additional' => 'nullable|string|max:20000',
            'url' => 'nullable|string|max:255',
            'features' => 'nullable|array|max:30',
            'features.*.icon' => 'nullable|string|max:60',
            'features.*.title' => 'required|string|max:255',
            'features.*.description' => 'nullable|string|max:2000',
            'technologies' => 'nullable|array|max:40',
            'technologies.*' => 'string|max:100',
            'is_active' => 'boolean',
            'order' => 'integer',
        ];

        return $item ? $this->partial($rules) : $rules;
    }

    private function addPortfolio(array $a): array
    {
        $data = $this->check($a, $this->portfolioRules(null) + ['main_image_url' => 'required|string', 'gallery_image_urls' => 'nullable|array|max:12', 'gallery_image_urls.*' => 'string']);
        $main = $this->fetchImage($data['main_image_url']);
        $gallery = array_map(fn ($u) => $this->fetchImage($u), $data['gallery_image_urls'] ?? []);
        $folder = Str::slug($data['title']) ?: 'projet';
        $item = PortfolioItem::create(collect($data)->except(['main_image_url', 'gallery_image_urls'])->all() + [
            'main_image' => $this->storeImage($main, $folder),
            'gallery_images' => array_map(fn ($img) => $this->storeImage($img, $folder), $gallery),
            'is_active' => $data['is_active'] ?? true, 'order' => $data['order'] ?? 0,
        ]);

        return ['added' => ['id' => $item->id, 'title' => $item->title, 'page' => url('/portfolio/'.$item->slug)]];
    }

    private function updatePortfolio(array $a): array
    {
        $item = PortfolioItem::findOrFail($this->check($a, ['id' => 'required|integer'])['id']);
        $data = $this->check($a, $this->portfolioRules($item) + [
            'main_image_url' => 'sometimes|string', 'add_gallery_image_urls' => 'sometimes|array|max:12', 'add_gallery_image_urls.*' => 'string',
            'gallery' => 'sometimes|array', 'gallery.*' => ['string', Rule::in($item->gallery_images ?? [])],
        ]);
        $main = isset($data['main_image_url']) ? $this->fetchImage($data['main_image_url']) : null;
        $added = array_map(fn ($u) => $this->fetchImage($u), $data['add_gallery_image_urls'] ?? []);
        $folder = Str::slug($data['title'] ?? $item->title) ?: 'projet';

        $gallery = $item->gallery_images ?? [];
        if (array_key_exists('gallery', $data)) {
            foreach (array_diff($gallery, $data['gallery']) as $removed) {
                @unlink(public_path($removed)); // as the delete button in the admin does
            }
            $gallery = array_values(array_unique($data['gallery']));
        }
        $fields = collect($data)->except(['id', 'main_image_url', 'add_gallery_image_urls', 'gallery'])->all();
        $fields['gallery_images'] = [...$gallery, ...array_map(fn ($img) => $this->storeImage($img, $folder), $added)];
        if ($main) {
            $fields['main_image'] = $this->storeImage($main, $folder);
        }
        $item->update($fields);

        return ['updated' => $item->fresh()->toArray()];
    }

    /**
     * Downloads an image the assistant points to. Only public https addresses, pinned to the IP that was checked
     * (no redirects), at most 2 MB, and the bytes must really be an image.
     *
     * @return array{0: string, 1: string} [bytes, extension]
     */
    private function fetchImage(string $url): array
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['image' => "$url: $why"]);
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            $fail('only https addresses are accepted.');
        }
        $host = $parts['host'];
        $port = $parts['port'] ?? 443;
        $ip = gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $fail('the address is not a public website.');
        }

        try {
            $response = Http::timeout(20)->withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => ["$host:$port:$ip"]],
                'progress' => function ($total, $done) {
                    if ($total > 2_000_000 || $done > 2_000_000) {
                        throw new \RuntimeException('too big');
                    }
                },
            ])->get($url);
        } catch (\Throwable) {
            $fail('could not download it (more than 2 MB, or the site did not answer).');
        }
        if (! $response->successful()) {
            $fail('the site answered '.$response->status().'.');
        }
        $bytes = $response->body();
        $info = @getimagesizefromstring($bytes);
        $ext = self::IMAGE_TYPES[$info['mime'] ?? ''] ?? null;
        if (! $ext || strlen($bytes) > 2_000_000) {
            $fail('it is not a JPEG, PNG, GIF or WebP image of at most 2 MB.');
        }

        return [$bytes, $ext];
    }

    /** Saves next to the images uploaded in the admin, under public/assets/img/portfolio. */
    private function storeImage(array $image, string $folder): string
    {
        [$bytes, $ext] = $image;
        $path = 'assets/img/portfolio/'.$folder.'/'.time().'_'.Str::random(8).'.'.$ext;
        if (! is_dir(dirname(public_path($path)))) {
            mkdir(dirname(public_path($path)), 0755, true);
        }
        file_put_contents(public_path($path), $bytes);

        return $path;
    }

    /* ---------- Other ---------- */

    private function testNotification(): array
    {
        $sent = app(FirebaseService::class)->sendToAllAdmins('Test Notification', 'This is a test notification from FobsDev Dashboard', ['type' => 'test']);

        return ['sent' => (bool) $sent, 'message' => $sent ? 'Test notification sent' : 'No devices registered or notification failed'];
    }

    private function delete(array $a): array
    {
        $v = $this->check($a, ['type' => ['required', Rule::in([...array_keys(self::TYPES), 'unimportant_messages'])], 'id' => 'required_unless:type,unimportant_messages|integer']);
        if ($v['type'] === 'unimportant_messages') {
            return ['deleted' => Contact::other()->delete().' unimportant messages'];
        }
        $model = self::TYPES[$v['type']]::findOrFail($v['id']);
        $name = $model->title ?? $model->company_name ?? $model->label ?? $model->full_name ?? $model->name ?? $model->number ?? null;
        $model->delete();

        return ['deleted' => trim("{$v['type']}:{$v['id']} {$name}")];
    }

    /* ---------- Helpers and shapes ---------- */

    private function check(array $data, array $rules): array
    {
        return Validator::make($data, $rules)->validate();
    }

    /** Update rules: each field is checked only when it is sent. */
    private function partial(array $rules): array
    {
        return array_map(fn ($r) => ['sometimes', ...(is_string($r) ? explode('|', $r) : $r)], $rules);
    }

    private function subject(string $about): Model
    {
        if (! preg_match('/^(lead|quote|project):(\d+)$/', $about, $m)) {
            throw ValidationException::withMessages(['about' => 'about must look like "project:3", "lead:12" or "quote:7".']);
        }

        return Relation::getMorphedModel($m[1])::find($m[2]) ?? throw ValidationException::withMessages(['about' => "No {$m[1]} with id {$m[2]}."]);
    }

    /** subject_type and subject_id for "project:3"; empty, null or "none" means about nothing. */
    private function subjectFields(?string $about): array
    {
        $s = in_array($about, [null, '', 'none'], true) ? null : $this->subject($about);

        return ['subject_type' => $s?->getMorphClass(), 'subject_id' => $s?->getKey()];
    }

    private function task(Task $t, bool $full = false): array
    {
        $s = $t->subject;

        return array_filter([
            'id' => $t->id, 'title' => $t->title, 'status' => $t->status, 'priority' => $t->priority, 'type' => $t->type,
            'due_on' => $t->due_on?->toDateString(), 'late' => (bool) $t->is_overdue, 'done' => (bool) $t->done_at,
            'estimate_hours' => $t->estimate === null ? null : (float) $t->estimate,
            'about' => $s ? $s->getMorphClass().':'.$s->getKey().' '.($s->title ?? $s->company_name ?? $s->full_name) : null,
            'sprint' => $t->sprint ? "{$t->sprint_id} {$t->sprint->name}" : null,
            'sub_tasks' => $t->checklist_progress,
            'added_by_ai' => $t->source === 'ia',
        ] + ($full ? ['notes' => $t->notes, 'checklist' => $t->checklist, 'page' => route('dashboard.tasks.show', $t)] : ['notes' => $t->notes ? Str::limit($t->notes, 200) : null]), fn ($v) => $v !== null);
    }

    private function sprint(Sprint $s): array
    {
        return array_filter(['id' => $s->id, 'project' => "project:{$s->project_id}", 'name' => $s->name, 'goal' => $s->goal, 'state' => $s->state,
            'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on->toDateString(), 'closed_on' => $s->closed_at?->toDateString()], fn ($v) => $v !== null);
    }

    private function lead(Lead $l, bool $full = false): array
    {
        return array_filter([
            'id' => $l->id, 'about' => "lead:{$l->id}", 'company' => $l->company_name, 'status' => $l->status, 'status_label' => $l->status_label,
            'priority' => $l->priority, 'contact' => $l->contact_person, 'phone' => $l->contact_phone, 'email' => $l->contact_email,
            'next_follow_up' => $l->next_follow_up_date?->toDateString(), 'last_contact' => $l->last_contact_date?->toDateString(), 'tags' => $l->tags ?: null,
        ] + ($full ? ['category' => $l->category, 'description' => $l->description, 'notes' => $l->notes, 'website' => $l->website_url] : []), fn ($v) => $v !== null && $v !== '');
    }

    private function project(Project $p): array
    {
        return [
            'id' => $p->id, 'about' => "project:{$p->id}", 'title' => $p->title, 'client' => $p->client_name, 'internal' => ! $p->client_name,
            'status' => $p->status, 'price' => (float) $p->amount, 'paid' => (float) $p->paid, 'balance' => (float) $p->balance, 'due_on' => $p->due_on?->toDateString(),
        ];
    }

    private function quote(Quote $q): array
    {
        return [
            'id' => $q->id, 'about' => "quote:{$q->id}", 'name' => $q->full_name, 'company' => $q->company, 'email' => $q->email, 'phone' => $q->phone,
            'project' => $q->project_type_label, 'budget' => $q->budget_label, 'deadline' => $q->deadline, 'status' => $q->status, 'received' => $q->created_at->toDateString(),
        ];
    }

    private function message(Contact $c): array
    {
        return array_filter([
            'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'subject' => $c->subject, 'status' => $c->status,
            'excerpt' => Str::limit((string) $c->message, 160), 'set_aside_because' => $c->flags ?: null, 'received' => $c->created_at->toDateString(),
        ], fn ($v) => $v !== null);
    }

    private function journal(Activity $x): array
    {
        return ['id' => $x->id, 'type' => $x->type, 'on' => $x->happened_at->toDateString(), 'body' => $x->body];
    }

    private function payment(Payment $p): array
    {
        return [
            'id' => $p->id, 'number' => $p->number, 'project' => "project:{$p->project_id} ".$p->project?->title, 'amount' => (float) $p->amount,
            'method' => $p->method, 'paid_on' => $p->paid_on->toDateString(), 'note' => $p->note, 'receipt' => route('dashboard.payments.receipt', $p),
        ];
    }

    private function expense(Expense $e): array
    {
        return array_filter([
            'id' => $e->id, 'label' => $e->label, 'amount' => (float) $e->amount, 'category' => $e->category, 'spent_on' => $e->spent_on->toDateString(),
            'project_id' => $e->project_id, 'note' => $e->note, 'recurring_expense_id' => $e->recurring_expense_id,
        ], fn ($v) => $v !== null);
    }
}
