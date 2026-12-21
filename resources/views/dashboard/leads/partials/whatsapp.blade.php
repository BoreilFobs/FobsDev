{{-- "Écrire sur WhatsApp": the sector's message (or the AI's) to read and edit, sent from the linked phone. --}}
@php
    $waStatus = App\Services\WhatsApp::status();
    $waOpen = $waStatus['state'] === 'open';
@endphp
<x-admin.modal id="message-whatsapp" :title="'WhatsApp à '.$lead->company_name" :open="$errors->has('wa_text') || old('wa_text') !== null">
    <form action="{{ route('dashboard.leads.whatsapp', $lead) }}" method="POST">
        @csrf
        <div class="modal-body d-grid gap-3">
            @unless($waOpen)
                <div class="alert alert-warning mb-0">
                    {{ $waStatus['error'] ?? 'WhatsApp n’est pas relié à votre téléphone.' }}
                    <a href="{{ route('dashboard.whatsapp', ['lier' => 1]) }}#telephone">Relier le téléphone</a>, ou <a href="{{ $wa }}" target="_blank" rel="noopener">ouvrez la conversation dans WhatsApp</a>.
                </div>
            @endunless
            <p class="mb-0 text-muted">Au {{ $lead->contact_phone }}, depuis votre numéro WhatsApp.</p>
            <div>
                <label class="form-label" for="wa-text">Message</label>
                <textarea class="form-control @error('wa_text') is-invalid @enderror" id="wa-text" name="wa_text" rows="7" maxlength="4000" required>{{ old('wa_text', App\Services\Prospection::draft($lead)) }}</textarea>
                @error('wa_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <span class="form-text">Le message du secteur « {{ App\Models\Lead::getCategories()[$lead->category] ?? 'Autre' }} », modifiable ici ou sur la page <a href="{{ route('dashboard.whatsapp') }}#modeles">Prospection WhatsApp</a>.</span>
            </div>
            <div class="row g-3 align-items-end">
                <div class="col-sm-6">
                    <label class="form-label" for="wa-follow">Relancer le</label>
                    <input class="form-control" type="date" id="wa-follow" name="follow_up_on" value="{{ old('follow_up_on', today()->addDays(3)->toDateString()) }}" min="{{ today()->toDateString() }}">
                </div>
                @if(App\Services\Prospection::aiAvailable())
                    <div class="col-sm-6">
                        <button type="submit" class="btn btn-outline-secondary w-100" formaction="{{ route('dashboard.leads.whatsappDraft', $lead) }}" formnovalidate><i class="bi bi-stars" aria-hidden="true"></i>Rédiger avec l’IA</button>
                    </div>
                @endif
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
            <button type="submit" class="btn btn-primary" @disabled(! $waOpen)><i class="bi bi-send" aria-hidden="true"></i>Envoyer sur WhatsApp</button>
        </div>
    </form>
</x-admin.modal>
