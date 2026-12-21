<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Services\FirebaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class QuoteController extends Controller
{
    protected $firebase;

    public function __construct(FirebaseService $firebase)
    {
        $this->firebase = $firebase;
    }

    // Afficher le formulaire de devis (public)
    public function create()
    {
        return view('quote.create');
    }

    // Sauvegarder la demande de devis
    public function store(Request $request)
    {
        // "www.monsite.cm" is how people write an address: add the https:// the url rule wants
        $url = trim((string) $request->input('existing_site_url'));
        $request->merge(['existing_site_url' => $url === '' ? null : (preg_match('~^https?://~i', $url) ? $url : 'https://'.$url)]);

        $in = fn (array $options) => Rule::in(array_keys($options));
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:20',
            'company' => 'nullable|string|max:255',
            'city' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'activity' => 'required|string|max:255',
            'project_type' => ['required', $in(Quote::PROJECT_TYPES)],
            'goal' => ['required', $in(Quote::GOALS)],
            'target_audience' => 'required|string|max:2000',
            'project_description' => 'required|string|max:5000',
            'number_of_pages' => 'nullable|integer|min:1|max:500',
            'products' => ['required_if:project_type,e_commerce', 'nullable', $in(Quote::PRODUCTS)],
            'payments' => 'required_if:project_type,e_commerce|nullable|array',
            'payments.*' => [$in(Quote::PAYMENTS)],
            'platforms' => ['required_if:project_type,application_mobile', 'nullable', $in(Quote::PLATFORMS)],
            'user_roles' => 'required_if:project_type,application_web,application_mobile|nullable|string|max:2000',
            'has_existing_site' => 'boolean',
            'existing_site_url' => 'required_if:project_type,refonte|nullable|url|max:255',
            'site_issues' => 'required_if:project_type,refonte|nullable|string|max:2000',
            'features' => 'nullable|array',
            'features.*' => [$in(Quote::FEATURES)],
            'need_content_writing' => 'required|boolean',
            'need_photos' => 'required|boolean',
            'need_logo_design' => 'required|boolean',
            'need_hosting' => 'required|boolean',
            'maintenance' => ['required', $in(Quote::MAINTENANCE)],
            'budget' => ['required', $in(Quote::BUDGETS)],
            'deadline' => ['required', $in(Quote::DEADLINES)],
            'design_preferences' => 'nullable|string|max:2000',
            'color_preferences' => 'nullable|string|max:255',
            'reference_sites' => 'nullable|string|max:2000',
            'preferred_technologies' => 'nullable|array',
            'additional_info' => 'nullable|string|max:5000',
            'competitors' => 'nullable|array',
        ]);

        // drop what was typed for another type of project before the visitor changed their mind
        foreach (Quote::ONLY_FOR as $field => $types) {
            if (! in_array($validated['project_type'], $types, true)) {
                $validated[$field] = null;
            }
        }
        $validated['has_existing_site'] = $validated['project_type'] === 'refonte' || $request->boolean('has_existing_site');
        if (! $validated['has_existing_site']) {
            $validated['existing_site_url'] = null;
        }

        $quote = Quote::create($validated);

        // Send push notification to admin
        try {
            $this->firebase->notifyNewQuote($quote);
        } catch (\Exception $e) {
            Log::error('Failed to send quote notification: ' . $e->getMessage());
        }

        return redirect()->route('quote.success')->with('success', 'Votre demande de devis a été envoyée avec succès ! Nous vous répondrons dans les plus brefs délais.');
    }

    // Page de confirmation
    public function success()
    {
        return view('quote.success');
    }

    // Dashboard - Liste des devis
    public function index()
    {
        $quotes = Quote::latest()->paginate(20);
        // totals over every quote, not only the current page
        $counts = Quote::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        return view('dashboard.quotes.index', compact('quotes', 'counts'));
    }

    // Dashboard - Voir un devis
    public function show(Quote $quote)
    {
        return view('dashboard.quotes.show', compact('quote'));
    }

    // Dashboard - Mettre à jour le statut
    public function updateStatus(Request $request, Quote $quote)
    {
        $request->validate([
            'status' => 'required|in:nouveau,en_cours,devis_envoye,accepte,refuse,termine',
            'admin_notes' => 'nullable|string'
        ]);

        $oldStatus = $quote->status;

        $quote->update([
            'status' => $request->status,
            'admin_notes' => $request->admin_notes
        ]);

        // Send notification if status changed
        if ($oldStatus !== $request->status) {
            $this->firebase->notifyQuoteStatusUpdate($quote, $oldStatus, $request->status);
        }

        return redirect()->back()->with('success', 'Statut mis à jour avec succès !');
    }

    // Dashboard - Supprimer un devis
    public function destroy(Quote $quote)
    {
        $quote->delete();
        return redirect()->route('dashboard.quotes.index')->with('success', 'Devis supprimé avec succès !');
    }
}
