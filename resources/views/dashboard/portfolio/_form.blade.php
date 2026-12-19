{{-- Shared by create and edit. $portfolioItem is null on create. --}}
@php
    $p = $portfolioItem ?? null;
    $active = (bool) old('is_active', $p?->is_active ?? true);
    $field = fn ($name) => $errors->has($name) ? 'form-control is-invalid' : 'form-control';
@endphp

<form action="{{ $p ? route('dashboard.portfolio.update', $p->id) : route('dashboard.portfolio.store') }}" method="POST" enctype="multipart/form-data"
      id="portfolioForm" data-portfolio-form
      data-features="{{ old('features', json_encode($p?->features ?? [])) }}"
      data-technologies="{{ old('technologies', json_encode($p?->technologies ?? [])) }}">
    @csrf
    @if($p) @method('PUT') @endif

    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <section class="card mb-3">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-info-circle" aria-hidden="true"></i>Informations</h3>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="title" class="form-label">Titre du projet<span class="req">*</span></label>
                            <input type="text" class="{{ $field('title') }}" id="title" name="title" value="{{ old('title', $p?->title) }}" required>
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="slug" class="form-label">Adresse de la page</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text">fobs.dev/</span>
                                <input type="text" class="{{ $field('slug') }}" id="slug" name="slug" value="{{ old('slug', $p?->slug) }}" placeholder="créée depuis le titre">
                                @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="category" class="form-label">Catégorie<span class="req">*</span></label>
                            <input type="text" class="{{ $field('category') }}" id="category" name="category" value="{{ old('category', $p?->category) }}" placeholder="ex. Développement web et mobile" required>
                            @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label for="client" class="form-label">Client</label>
                            <input type="text" class="{{ $field('client') }}" id="client" name="client" value="{{ old('client', $p?->client) }}">
                            @error('client')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label for="project_date" class="form-label">Date du projet</label>
                            <input type="text" class="{{ $field('project_date') }}" id="project_date" name="project_date" value="{{ old('project_date', $p?->project_date) }}" placeholder="ex. juin 2025">
                            @error('project_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="project_url_external" class="form-label">Lien vers le projet en ligne</label>
                            <input type="url" class="{{ $field('project_url_external') }}" id="project_url_external" name="project_url_external" value="{{ old('project_url_external', $p?->project_url_external) }}" placeholder="https://">
                            @error('project_url_external')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label for="project_url_external_text" class="form-label">Texte du lien</label>
                            <input type="text" class="{{ $field('project_url_external_text') }}" id="project_url_external_text" name="project_url_external_text" value="{{ old('project_url_external_text', $p?->project_url_external_text) }}" placeholder="ex. Voir le site">
                            @error('project_url_external_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-text-paragraph" aria-hidden="true"></i>Contenu</h3>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description courte<span class="req">*</span></label>
                        <textarea class="{{ $field('description') }}" id="description" name="description" rows="2" required aria-describedby="description-help">{{ old('description', $p?->description) }}</textarea>
                        <span class="form-text" id="description-help">Affichée dans la liste des projets.</span>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="overview" class="form-label">Présentation, premier paragraphe</label>
                        <textarea class="{{ $field('overview') }}" id="overview" name="overview" rows="4">{{ old('overview', $p?->overview) }}</textarea>
                        @error('overview')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="overview_additional" class="form-label">Présentation, second paragraphe</label>
                        <textarea class="{{ $field('overview_additional') }}" id="overview_additional" name="overview_additional" rows="4">{{ old('overview_additional', $p?->overview_additional) }}</textarea>
                        @error('overview_additional')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-stars" aria-hidden="true"></i>Fonctionnalités clés</h3>
                    <div id="features-container"></div>
                    <input type="hidden" name="features" id="features-json">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-add-feature><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter une fonctionnalité</button>

                    <h3 class="form-section mt-4"><i class="bi bi-code-slash" aria-hidden="true"></i>Technologies</h3>
                    <div id="technologies-container"></div>
                    <input type="hidden" name="technologies" id="technologies-json">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-add-tech><i class="bi bi-plus-lg" aria-hidden="true"></i>Ajouter une technologie</button>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-4">
            <section class="card mb-3">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-toggles" aria-hidden="true"></i>Publication</h3>
                    <div class="mb-3">
                        <label for="is_active" class="form-label">Statut</label>
                        <select class="form-select @error('is_active') is-invalid @enderror" id="is_active" name="is_active">
                            <option value="1" @selected($active)>En ligne</option>
                            <option value="0" @selected(! $active)>Masqué</option>
                        </select>
                        @error('is_active')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="order" class="form-label">Ordre d’affichage</label>
                        <input type="number" class="{{ $field('order') }}" id="order" name="order" value="{{ old('order', $p?->order ?? 0) }}" min="0" aria-describedby="order-help">
                        <span class="form-text" id="order-help">Les plus petits nombres passent en premier.</span>
                        @error('order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </section>

            <section class="card mb-3">
                <div class="card-body">
                    <h3 class="form-section"><i class="bi bi-image" aria-hidden="true"></i>Images</h3>
                    @if($p)
                        <img src="{{ asset($p->main_image) }}" alt="Image principale actuelle" class="preview-img mb-3">
                    @endif
                    <div class="mb-3">
                        <label for="main_image" class="form-label">{{ $p ? 'Remplacer l’image principale' : 'Image principale' }}@unless($p)<span class="req">*</span>@endunless</label>
                        <input type="file" class="{{ $field('main_image') }}" id="main_image" name="main_image" accept="image/*" @unless($p) required @endunless aria-describedby="main-help">
                        <span class="form-text" id="main-help">{{ $p ? 'Laissez vide pour garder l’image actuelle. ' : '' }}800 × 600 px conseillé, 2 Mo maximum.</span>
                        @error('main_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="gallery_images" class="form-label">{{ $p ? 'Ajouter des images à la galerie' : 'Images de la galerie' }}</label>
                        <input type="file" class="form-control @error('gallery_images.*') is-invalid @enderror" id="gallery_images" name="gallery_images[]" accept="image/*" multiple aria-describedby="gallery-help">
                        <span class="form-text" id="gallery-help">Plusieurs images possibles, pour le diaporama de la page du projet.</span>
                        @error('gallery_images.*')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </section>
        </div>

        @if($p && count($p->gallery_images ?? []) > 0)
            <div class="col-12">
                <section class="card">
                    <div class="card-body">
                        <h3 class="form-section"><i class="bi bi-images" aria-hidden="true"></i>Galerie actuelle</h3>
                        <p class="form-text mt-0 mb-3">Glissez une image pour changer l’ordre ; il est enregistré tout de suite.</p>
                        <div class="gallery" data-gallery
                             data-reorder-url="{{ route('dashboard.portfolio.reorderGallery', $p->id) }}"
                             data-delete-url="{{ route('dashboard.portfolio.deleteGalleryImage', ['portfolio' => $p->id, 'index' => '__INDEX__']) }}">
                            @foreach($p->gallery_images as $index => $image)
                                <figure class="gallery-item m-0" data-index="{{ $index }}" draggable="true">
                                    <img src="{{ asset($image) }}" alt="Image {{ $index + 1 }} de la galerie" draggable="false">
                                    <figcaption class="bar">
                                        <span class="order">#{{ $index + 1 }}</span>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-delete-image aria-label="Supprimer l’image {{ $index + 1 }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>
        @endif

        <div class="col-12">
            <div class="form-actions">
                <a href="{{ route('dashboard.portfolio.index') }}" class="btn btn-outline-secondary">Annuler</a>
                <button type="submit" class="btn btn-gradient"><i class="bi bi-check-lg" aria-hidden="true"></i>{{ $p ? 'Enregistrer les modifications' : 'Créer le projet' }}</button>
            </div>
        </div>
    </div>
</form>
