@extends('dashboard.layout')

@section('title', 'Portfolio')
@section('page-title', 'Portfolio')

@section('content')
    <x-admin.page-head title="Portfolio" subtitle="Les projets affichés sur les pages de réalisation du site.">
        <x-slot:actions>
            <a href="{{ route('dashboard.portfolio.create') }}" class="btn btn-gradient"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter un projet</a>
        </x-slot:actions>
    </x-admin.page-head>

    <section class="card">
        @if($portfolioItems->isEmpty())
            <x-admin.empty icon="collection" text="Aucun projet dans le portfolio.">
                <a href="{{ route('dashboard.portfolio.create') }}" class="btn btn-gradient mt-2"><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter le premier projet</a>
            </x-admin.empty>
        @else
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-cards">
                        <thead>
                            <tr>
                                <th scope="col">Projet</th>
                                <th scope="col">Catégorie</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Ordre</th>
                                <th scope="col">Ajouté le</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($portfolioItems as $item)
                                <tr>
                                    <td data-label="">
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="{{ asset($item->main_image) }}" alt="" class="thumb" loading="lazy">
                                            <span>
                                                <b>{{ $item->title }}</b>
                                                <span class="cell-sub">/{{ $item->slug }}</span>
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Catégorie">{{ $item->category }}</td>
                                    <td data-label="Statut">
                                        <span class="badge bg-{{ $item->is_active ? 'success' : 'secondary' }}">{{ $item->is_active ? 'En ligne' : 'Masqué' }}</span>
                                    </td>
                                    <td data-label="Ordre" class="cell-id">{{ $item->order }}</td>
                                    <td data-label="Ajouté le">{{ $item->created_at->format('d/m/Y') }}</td>
                                    <td class="cell-actions text-end">
                                        <div class="btn-group">
                                            <a href="{{ route('portfolio.show', $item->slug) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Voir sur le site" aria-label="Voir {{ $item->title }} sur le site"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                                            <a href="{{ route('dashboard.portfolio.edit', $item->id) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil" aria-hidden="true"></i>Modifier</a>
                                            <form action="{{ route('dashboard.portfolio.destroy', $item->id) }}" method="POST" data-confirm="Supprimer le projet « {{ $item->title }} » ?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Supprimer {{ $item->title }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <x-admin.pager :items="$portfolioItems" />
        @endif
    </section>
@endsection
