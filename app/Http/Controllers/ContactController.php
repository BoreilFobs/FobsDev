<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Services\FirebaseService;
use App\Services\MessageFilter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ContactController extends Controller
{
    protected $firebase;

    public function __construct(FirebaseService $firebase)
    {
        $this->firebase = $firebase;
    }

    public function store(Request $request)
    {
        // bots post the second the page loads and fill every field, the hidden one too
        if ($request->filled('website') || ! $this->filledByHand($request->input('t'))) {
            Log::info('Contact form: bot blocked', ['ip' => $request->ip()]);

            return $this->sent($request); // looks like a success, so the bot learns nothing
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            // dns: the domain must exist and accept mail, so a typo can be fixed before sending
            'email' => 'required|email:rfc,dns|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
        ]);

        $flags = MessageFilter::flags($validated['name'], $validated['email'], $validated['subject'], $validated['message']);
        $contact = Contact::create($validated + ['flags' => $flags ?: null]);

        // only important messages ring the phone
        if (! $flags) {
            try {
                $this->firebase->notifyNewContact($contact);
            } catch (\Exception $e) {
                Log::error('Failed to send contact notification: ' . $e->getMessage());
            }
        }

        return $this->sent($request);
    }

    private function sent(Request $request)
    {
        // the homepage script posts with fetch; without JavaScript the form posts normally
        if ($request->ajax() || $request->wantsJson()) {
            return response('OK', 200);
        }

        return redirect()->back()->with('success', 'Votre message a été envoyé avec succès ! Nous vous répondrons dans les plus brefs délais.');
    }

    /** The form carries the time it was shown, encrypted. A person needs more than 3 seconds to fill it in. */
    private function filledByHand(mixed $shownAt): bool
    {
        try {
            return is_string($shownAt) && time() - (int) decrypt($shownAt, false) >= 3;
        } catch (DecryptException) {
            return false;
        }
    }

    public function index(Request $request)
    {
        $other = $request->query('tri') === 'autres';
        $search = trim((string) $request->query('q'));
        $contacts = ($other ? Contact::other() : Contact::important())
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('message', 'like', "%{$search}%")))
            ->latest()->paginate(20)->withQueryString();
        $counts = ['important' => Contact::important()->count(), 'other' => Contact::other()->count()];
        $newCount = Contact::important()->where('status', 'nouveau')->count();

        return view('dashboard.contacts.index', compact('contacts', 'newCount', 'counts', 'other', 'search'));
    }

    public function show(Contact $contact)
    {
        $contact->markAsRead();
        return view('dashboard.contacts.show', compact('contact'));
    }

    public function replied(Contact $contact)
    {
        $contact->update(['status' => $contact->status === 'repondu' ? 'lu' : 'repondu']);

        return back()->with('success', $contact->status === 'repondu' ? 'Marqué comme répondu.' : 'Marqué comme non répondu.');
    }

    /** Empties "Non importants" in one go. */
    public function destroyOther()
    {
        $count = Contact::other()->delete();

        return redirect()->route('dashboard.contacts.index')->with('success', "{$count} messages non importants supprimés.");
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();
        return redirect()->route('dashboard.contacts.index', $contact->flags ? ['tri' => 'autres'] : [])->with('success', 'Message supprimé avec succès.');
    }
}
