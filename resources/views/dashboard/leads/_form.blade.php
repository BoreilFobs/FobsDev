{{-- Shared by create and edit. $lead is null on create, where ?company_name=… and the like pre-fill it (from a message or a quote). --}}
@php
    $l = $lead ?? null;
    $v = $l ?? new App\Models\Lead(request()->only(['company_name', 'contact_person', 'contact_email', 'contact_phone', 'description', 'website_url', 'category']));
    $field = fn ($name, $base = 'form-control') => $errors->has($name) ? "$base is-invalid" : $base;
@endphp

<form action="{{ $l ? route('dashboard.leads.update', $l) : route('dashboard.leads.store') }}" method="POST">
    @csrf
    @if($l) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-12 col-xl-8 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-building" aria-hidden="true"></i>Entreprise</h3>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="company_name" class="form-label">Nom de l’entreprise<span class="req">*</span></label>
                            <input type="text" class="{{ $field('company_name') }}" id="company_name" name="company_name" value="{{ old('company_name', $v->company_name) }}" required>
                            @error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="category" class="form-label">Catégorie<span class="req">*</span></label>
                            <select class="{{ $field('category', 'form-select') }}" id="category" name="category" required>
                                <option value="">Choisir une catégorie</option>
                                @foreach(App\Models\Lead::getCategories() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('category', $v->category) == $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="maps_link" class="form-label">Lien Google Maps</label>
                            <input type="url" class="{{ $field('maps_link') }}" id="maps_link" name="maps_link" value="{{ old('maps_link', $v->maps_link) }}" placeholder="https://maps.google.com/…" aria-describedby="maps-help">
                            <span class="form-text" id="maps-help">Facultatif. Un seul prospect par fiche Google Maps.</span>
                            @error('maps_link')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="website_url" class="form-label">Site web</label>
                            <input type="url" class="{{ $field('website_url') }}" id="website_url" name="website_url" value="{{ old('website_url', $v->website_url) }}" placeholder="https://">
                            @error('website_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label">Description<span class="req">*</span></label>
                            <textarea class="{{ $field('description') }}" id="description" name="description" rows="4" required aria-describedby="description-help">{{ old('description', $v->description) }}</textarea>
                            <span class="form-text" id="description-help">L’entreprise, et ce que vous pourriez lui proposer.</span>
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-person" aria-hidden="true"></i>Contact</h3>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="contact_person" class="form-label">Personne à contacter</label>
                            <input type="text" class="{{ $field('contact_person') }}" id="contact_person" name="contact_person" value="{{ old('contact_person', $v->contact_person) }}">
                            @error('contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label for="contact_email" class="form-label">E-mail</label>
                            <input type="email" class="{{ $field('contact_email') }}" id="contact_email" name="contact_email" value="{{ old('contact_email', $v->contact_email) }}">
                            @error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label for="contact_phone" class="form-label">Téléphone</label>
                            <input type="tel" class="{{ $field('contact_phone') }}" id="contact_phone" name="contact_phone" value="{{ old('contact_phone', $v->contact_phone) }}">
                            @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-4">
            <section class="card">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-sliders" aria-hidden="true"></i>Suivi</h3>
                    <div class="mb-3">
                        <label for="status" class="form-label">Statut<span class="req">*</span></label>
                        <select class="{{ $field('status', 'form-select') }}" id="status" name="status" required>
                            @foreach(App\Models\Lead::getStatuses() as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $v->status ?? 'not_touched') == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="priority" class="form-label">Priorité</label>
                        <select class="{{ $field('priority', 'form-select') }}" id="priority" name="priority">
                            @foreach(App\Models\Lead::getPriorities() as $value => $label)
                                <option value="{{ $value }}" @selected(old('priority', $v->priority ?? 'medium') == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('priority')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="estimated_value" class="form-label">Valeur estimée (€)</label>
                        <input type="number" class="{{ $field('estimated_value') }}" id="estimated_value" name="estimated_value" value="{{ old('estimated_value', $v->estimated_value) }}" step="0.01" min="0">
                        @error('estimated_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="next_follow_up_date" class="form-label">Prochaine relance</label>
                        <input type="date" class="{{ $field('next_follow_up_date') }}" id="next_follow_up_date" name="next_follow_up_date" value="{{ old('next_follow_up_date', $v->next_follow_up_date?->format('Y-m-d')) }}" @unless($l) min="{{ date('Y-m-d') }}" @endunless>
                        @error('next_follow_up_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="notes" class="form-label">Notes privées</label>
                        <textarea class="{{ $field('notes') }}" id="notes" name="notes" rows="4" aria-describedby="notes-help">{{ old('notes', $v->notes) }}</textarea>
                        <span class="form-text" id="notes-help">Jamais visibles par le client.</span>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </section>
        </div>

        <div class="col-12">
            <div class="form-actions">
                <a href="{{ $l ? route('dashboard.leads.show', $l) : route('dashboard.leads.index') }}" class="btn btn-outline-secondary">Annuler</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $l ? 'Enregistrer les modifications' : 'Créer le prospect' }}</button>
                {{-- after the main button: Enter in a field must only save --}}
                @if(! $l && App\Services\WhatsApp::configured() && App\Services\Assistant::enabled())
                    <button type="submit" name="start" value="1" class="btn btn-outline-secondary"><i class="bi bi-chat-dots" aria-hidden="true"></i>Créer et lancer la discussion avec l’IA</button>
                @endif
            </div>
        </div>
    </div>
</form>
