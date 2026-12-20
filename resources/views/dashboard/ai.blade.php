@extends('dashboard.layout')

@section('title', 'Accès IA')
@section('page-title', 'Accès IA')

@section('content')
    <x-admin.page-head title="Accès IA" subtitle="Donnez à un assistant comme Claude une adresse privée : il pourra faire dans ce tableau de bord tout ce que vous faites à la main." />

    <div class="row g-3">
        <div class="col-12 col-xl-7 d-grid gap-3 align-content-start">
            @if(session('mcp_url'))
                <section class="card ai-key" aria-live="polite">
                    <div class="card-header"><h5><i class="bi bi-key" aria-hidden="true"></i>Votre adresse privée</h5></div>
                    <div class="card-body">
                        <p>Copiez-la maintenant : elle ne sera plus affichée. Quiconque la connaît peut lire et écrire dans votre tableau de bord.</p>
                        <div class="d-flex gap-2">
                            <label class="visually-hidden" for="mcp-url">Adresse privée</label>
                            <input class="form-control font-monospace" id="mcp-url" value="{{ session('mcp_url') }}" readonly>
                            <button type="button" class="btn btn-primary" data-copy="#mcp-url"><i class="bi bi-clipboard" aria-hidden="true"></i>Copier</button>
                        </div>
                    </div>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-plug" aria-hidden="true"></i>Brancher Claude</h5></div>
                <div class="card-body">
                    <ol class="ai-steps">
                        <li><b>Sur claude.ai, l’application ou Claude Desktop :</b> Paramètres, Connecteurs, Ajouter un connecteur personnalisé. Nom : FobsDev. Adresse : celle copiée ci-dessus. Aucun identifiant à ajouter.</li>
                        <li><b>Dans Claude Code :</b> <code>claude mcp add --transport http fobsdev &lt;adresse&gt;</code></li>
                        <li>Demandez par exemple : « Qu’est-ce que j’ai à faire aujourd’hui ? », « Ajoute une tâche : envoyer la maquette à Akwa vendredi », « J’ai appelé La Fourchette, ils rappellent le 5 », « Note 15 000 de forfait internet », « Crée le projet FobsSMS v3 avec ces cinq tâches », « Le Pressing Royal a payé 100 000 par Mobile Money ».</li>
                    </ol>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h5><i class="bi bi-list-check" aria-hidden="true"></i>Ce que l’assistant peut faire</h5></div>
                <div class="card-body">
                    <p>Tout ce que vous faites ici à la main.</p>
                    <dl class="details">
                        <dt>Lire</dt><dd>La journée, les tâches par projet, les prospects, les devis, les messages en entier, les projets et leurs paiements, la comptabilité, le portfolio.</dd>
                        <dt>Ajouter</dt><dd>Des projets clients ou internes, des tâches, des prospects, des échanges dans le journal, des paiements avec leur reçu, des dépenses ponctuelles ou récurrentes, des projets au portfolio (images à partir d’un lien https).</dd>
                        <dt>Modifier</dt><dd>Tout ce qui précède, l’étape d’un devis, l’état d’un message, la mise en pause d’une dépense récurrente, la devise.</dd>
                        <dt>Supprimer</dt><dd>N’importe quel élément. Il doit vous demander confirmation avant, et Claude vous la demande aussi.</dd>
                        <dt>Jamais</dt><dd>Créer, remplacer ou couper cet accès : cela reste ici, entre vos mains.</dd>
                    </dl>
                    <p class="form-text mb-0">Ce qu’il ajoute porte le badge « Ajoutée par l’IA » dans les tâches.</p>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-5 d-grid gap-3 align-content-start">
            <section class="card">
                <div class="card-header"><h5><i class="bi bi-shield-lock" aria-hidden="true"></i>État</h5></div>
                <div class="card-body d-grid gap-3">
                    @if($active)
                        <p class="mb-0"><span class="badge bg-success">Activé</span>
                            {{ $lastUsed ? 'Dernière utilisation '.\Illuminate\Support\Carbon::parse($lastUsed)->locale('fr')->diffForHumans().'.' : 'Pas encore utilisé.' }}</p>
                        <form action="{{ route('dashboard.ai.generate') }}" method="POST" data-confirm="Créer une nouvelle adresse ? L’ancienne cessera de fonctionner et il faudra la remplacer dans Claude.">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary w-100"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Remplacer l’adresse</button>
                        </form>
                        <form action="{{ route('dashboard.ai.revoke') }}" method="POST" data-confirm="Couper l’accès IA ? L’assistant ne pourra plus rien lire ni écrire.">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-x-octagon" aria-hidden="true"></i>Couper l’accès</button>
                        </form>
                    @else
                        <p class="mb-0"><span class="badge bg-secondary">Désactivé</span> Aucun assistant n’a accès.</p>
                        <form action="{{ route('dashboard.ai.generate') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-key" aria-hidden="true"></i>Créer l’adresse privée</button>
                        </form>
                    @endif
                    <p class="form-text mb-0">Si l’adresse a pu être vue par quelqu’un d’autre, remplacez-la : l’ancienne cesse aussitôt de fonctionner.</p>
                </div>
            </section>
        </div>
    </div>
@endsection
