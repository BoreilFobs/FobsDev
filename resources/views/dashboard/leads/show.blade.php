@extends('dashboard.layout')

@section('title', $lead->company_name)
@section('page-title', 'Prospects')

@php
    $category = App\Models\Lead::getCategories()[$lead->category] ?? $lead->category;
    $statuses = App\Models\Lead::getStatuses();
    $keys = array_keys($statuses);
    $step = array_search($lead->status, $keys);
    $next = $keys[$step + 1] ?? null;
    $wa = whatsapp_url($lead->contact_phone);
    // most saved links are short maps.app.goo.gl links (no embeddable map); one is a Tripadvisor page
    $mapHost = preg_replace('/^www\./', '', (string) parse_url((string) $lead->maps_link, PHP_URL_HOST));
    $mapLabel = str_contains($mapHost, 'goo') ? 'Google Maps' : $mapHost;
    $tasks = $lead->tasks()->orderByRaw('done_at is not null')->orderByRaw('due_on is null')->orderBy('due_on')->get();
@endphp

@section('content')
    <x-admin.page-head :title="$lead->company_name" :subtitle="$category.($lead->contact_person ? ', '.$lead->contact_person : '')" :back="route('dashboard.leads.index')">
        <x-slot:meta>
            <div class="chips mt-2">
                <span class="badge bg-{{ $lead->priority_color }}">Priorité {{ mb_strtolower($lead->priority_label) }}</span>
                @if($lead->is_overdue)<span class="badge bg-danger">Relance en retard</span>@endif
            </div>
        </x-slot:meta>
        <x-slot:actions>
            @if($lead->contact_phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->contact_phone) }}" class="btn btn-outline-secondary"><i class="bi bi-telephone" aria-hidden="true"></i>Appeler</a>@endif
            @if($wa && App\Services\WhatsApp::configured())
                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#message-whatsapp"><i class="bi bi-whatsapp" aria-hidden="true"></i>Écrire sur WhatsApp</button>
            @elseif($wa)
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-outline-success"><i class="bi bi-whatsapp" aria-hidden="true"></i>WhatsApp</a>
            @endif
            @if($lead->contact_email)<a href="mailto:{{ $lead->contact_email }}" class="btn btn-outline-secondary"><i class="bi bi-envelope" aria-hidden="true"></i>E-mail</a>@endif
            @if($lead->maps_link)<a href="{{ $lead->maps_link }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $mapLabel }}</a>@endif
            <a href="{{ route('dashboard.leads.edit', $lead) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil" aria-hidden="true"></i>Modifier</a>
        </x-slot:actions>
    </x-admin.page-head>

    {{-- where the lead stands, and the one-click move to the next step --}}
    <section class="card mb-3">
        <div class="card-body steps-card">
            <ol class="steps" aria-label="Étapes">
                @foreach($statuses as $value => $label)
                    <li @class(['is-done' => $loop->index < $step, 'is-current' => $loop->index === $step]) @if($loop->index === $step) aria-current="step" @endif>{{ $label }}</li>
                @endforeach
            </ol>
            <div class="steps-actions">
                @if($next)
                    <form action="{{ route('dashboard.leads.updateStatus', $lead) }}" method="POST">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ $next }}">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-arrow-right" aria-hidden="true"></i>Passer à « {{ $statuses[$next] }} »</button>
                    </form>
                @endif
                <form action="{{ route('dashboard.leads.updateStatus', $lead) }}" method="POST" class="d-flex gap-2">
                    @csrf @method('PATCH')
                    <label for="quick_status" class="visually-hidden">Choisir une autre étape</label>
                    <select class="form-select" id="quick_status" name="status">
                        @foreach($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($lead->status == $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline-secondary">Changer</button>
                </form>
                @if($lead->projects->isEmpty())
                    <a href="{{ route('dashboard.projects.create', ['lead' => $lead->id]) }}" class="btn btn-outline-primary"><i class="bi bi-briefcase" aria-hidden="true"></i>Contrat signé : créer le projet</a>
                @endif
            </div>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-12 col-lg-8 d-grid gap-3 align-content-start">
            <x-admin.journal :subject="$lead" type="lead" />

            @if($lead->description)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-file-text" aria-hidden="true"></i>Description</h5></div>
                    <div class="card-body"><p class="prose mb-0">{{ $lead->description }}</p></div>
                </section>
            @endif

            @if($lead->notes)
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-sticky" aria-hidden="true"></i>Notes privées</h5></div>
                    <div class="card-body"><p class="prose mb-0">{{ $lead->notes }}</p></div>
                </section>
            @endif

        </div>

        <div class="col-12 col-lg-4 d-grid gap-3 align-content-start">
            @if(App\Services\WhatsApp::configured() && $lead->contact_phone)
                <section class="card" id="assistant">
                    <div class="card-header"><h5><i class="bi bi-robot" aria-hidden="true"></i>Assistant WhatsApp</h5></div>
                    <div class="card-body d-grid gap-2">
                        @if($lead->assistant_question)
                            <p class="mb-0"><span class="badge bg-primary">Question pour vous</span></p>
                            <p class="mb-0" style="white-space: pre-line">{{ $lead->assistant_question }}</p>
                            <p class="form-text m-0">Il continue la conversation en attendant. Répondez à son message sur votre numéro personnel, ou commencez par #{{ $lead->id }}.</p>
                        @elseif($lead->assistant)
                            <p class="mb-0"><span class="badge bg-success">Il répond à ce prospect</span>@unless(App\Services\Assistant::enabled()) <span class="text-muted">quand vous l’activerez</span>@endunless</p>
                        @else
                            <p class="text-muted mb-0">Il ne répond pas à ce prospect : c’est vous qui écrivez.</p>
                        @endif
                        @if(! $lead->activities()->where('type', 'whatsapp')->exists())
                            <form action="{{ route('dashboard.whatsapp.batch') }}" method="POST">
                                @csrf
                                <input type="hidden" name="lead_ids[]" value="{{ $lead->id }}">
                                <input type="hidden" name="mode" value="conversation">
                                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-chat-dots" aria-hidden="true"></i>Lancer la discussion avec l’IA</button>
                            </form>
                            <p class="form-text m-0">L’IA écrit {{ Str::limit(App\Services\Assistant::openerLabel(), 90) }}, puis mène la conversation jusqu’à votre offre, avec les arguments de son secteur. Sans réponse, elle relance.</p>
                            @error('lead_ids')<p class="text-danger small mb-0">{{ $message }}</p>@enderror
                        @endif
                        <form action="{{ route('dashboard.leads.assistant', $lead) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="on" value="{{ $lead->assistant ? 0 : 1 }}">
                            <button type="submit" class="btn btn-outline-secondary w-100"><i class="bi bi-{{ $lead->assistant ? 'pause' : 'play' }}" aria-hidden="true"></i>{{ $lead->assistant ? 'Mettre l’assistant en pause' : 'Laisser l’assistant répondre' }}</button>
                        </form>
                        @error('assistant')<p class="text-danger small mb-0">{{ $message }}</p>@enderror
                    </div>
                </section>
            @endif
            <section class="card" id="etiquettes">
                <div class="card-header"><h5><i class="bi bi-tags" aria-hidden="true"></i>Étiquettes</h5></div>
                <div class="card-body d-grid gap-2">
                    @if($lead->tags)
                        <ul class="chips list-unstyled mb-0">
                            @foreach($lead->tags as $tag)
                                <li>
                                    <form action="{{ route('dashboard.leads.tags', $lead) }}" method="POST" class="tag">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="remove" value="{{ $tag }}">
                                        <a href="{{ route('dashboard.leads.index', ['tag' => $tag]) }}" title="Les prospects avec cette étiquette">{{ $tag }}</a>
                                        <button type="submit" aria-label="Retirer l’étiquette {{ $tag }}"><i class="bi bi-x" aria-hidden="true"></i></button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-muted mb-0">Aucune étiquette.</p>
                    @endif
                    <form action="{{ route('dashboard.leads.tags', $lead) }}" method="POST" class="d-flex gap-2">
                        @csrf
                        @method('PATCH')
                        <label for="tag-add" class="visually-hidden">Ajouter une étiquette</label>
                        <input class="form-control" id="tag-add" name="add" list="tag-list" maxlength="40" placeholder="Ajouter une étiquette" required>
                        <datalist id="tag-list">@foreach(array_diff(App\Services\Assistant::tags(), $lead->tags ?? []) as $tag)<option value="{{ $tag }}">@endforeach</datalist>
                        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-check2-square" aria-hidden="true"></i>Tâches</h5></div>
                @if($tasks->isNotEmpty())
                    <ul class="tasks">
                        @foreach($tasks as $task)<x-admin.task :task="$task" :show-subject="false" />@endforeach
                    </ul>
                @endif
                <div class="card-body">
                    <x-admin.task-add :subject="'lead:'.$lead->id" />
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-calendar-event" aria-hidden="true"></i>Suivi</h5></div>
                <div class="card-body">
                    <dl class="details">
                        <dt>Prochaine relance</dt>
                        <dd>@if($lead->next_follow_up_date)<span @class(['task-due', 'is-late' => $lead->is_overdue])>{{ day_label($lead->next_follow_up_date) }}</span>@else Non prévue @endif</dd>
                        <dt>Dernier contact</dt><dd>{{ $lead->last_contact_date?->format('d/m/Y') ?? 'Jamais' }}</dd>
                        @if($lead->estimated_value)<dt>Valeur estimée</dt><dd>{{ money($lead->estimated_value) }}</dd>@endif
                        @if($lead->contact_email)<dt>E-mail</dt><dd><a href="mailto:{{ $lead->contact_email }}">{{ $lead->contact_email }}</a></dd>@endif
                        @if($lead->contact_phone)<dt>Téléphone</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->contact_phone) }}">{{ $lead->contact_phone }}</a></dd>@endif
                        @if($lead->website_url)<dt>Site web</dt><dd><a href="{{ $lead->website_url }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($lead->website_url, '/')) }}</a></dd>@endif
                        <dt>Ajouté le</dt><dd>{{ $lead->created_at->format('d/m/Y') }}</dd>
                    </dl>
                    @unless($lead->contact_person || $lead->contact_email || $lead->contact_phone)
                        <p class="text-muted mb-0 mt-3">Aucun contact enregistré. <a href="{{ route('dashboard.leads.edit', $lead) }}">En ajouter un</a></p>
                    @endunless
                </div>
            </section>

            @if($lead->projects->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h5><i class="bi bi-briefcase" aria-hidden="true"></i>Projets</h5></div>
                    @foreach($lead->projects as $project)
                        <a href="{{ route('dashboard.projects.show', $project) }}" class="feed-item">
                            <span class="feed-main"><b>{{ $project->title }}</b><span class="cell-sub">{{ money($project->amount) }}</span></span>
                            <span class="feed-end"><span class="badge bg-{{ $project->status_color }}">{{ $project->status_label }}</span></span>
                        </a>
                    @endforeach
                </section>
            @endif

            <form action="{{ route('dashboard.leads.destroy', $lead) }}" method="POST" data-confirm="Supprimer définitivement le prospect {{ $lead->company_name }} ?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i>Supprimer le prospect</button>
            </form>
        </div>
    </div>
    @if($wa && App\Services\WhatsApp::configured())
        @include('dashboard.leads.partials.whatsapp', ['wa' => $wa])
    @endif
@endsection
