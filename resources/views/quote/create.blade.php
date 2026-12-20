@extends('layouts.page')
@section('title', 'Demande de devis')
@section('description', 'Décrivez votre projet de site ou d’application à Boreil Fobasso pour recevoir un devis.')

@php
    // Field names and values are the ones QuoteController@store validates and the dashboard reads.
    $features = ['formulaire_contact' => 'Formulaire de contact', 'galerie_photos' => 'Galerie photos ou portfolio', 'blog' => 'Blog ou actualités', 'reservation_en_ligne' => 'Réservation en ligne', 'espace_client' => 'Espace client ou membre', 'paiement_en_ligne' => 'Paiement en ligne', 'multilingue' => 'Site en plusieurs langues', 'chat_en_ligne' => 'Chat en direct', 'seo_optimisation' => 'Référencement (SEO)', 'integration_reseaux_sociaux' => 'Liens avec les réseaux sociaux'];
    $techs = ['WordPress', 'Laravel', 'React', 'Vue.js', 'Flutter', 'Shopify'];
    $extras = ['need_content_writing' => ['Rédaction des textes', 'Vous voulez de l’aide pour écrire le contenu.'], 'need_logo_design' => ['Logo', 'Création ou refonte de votre logo.'], 'need_hosting' => ['Hébergement', 'Hébergement et nom de domaine.']];
    $on = fn (string $name, string $value) => in_array($value, (array) old($name, []), true);
    $hint = fn (string $name) => ['email' => 'Adresse e-mail invalide.', 'existing_site_url' => 'Adresse invalide : commencez par https://', 'budget_range' => 'Indiquez un montant d’au moins 100 €.', 'number_of_pages' => 'Un nombre entier, 1 ou plus.'][$name] ?? 'Champ obligatoire ou mal rempli.';
@endphp

@section('content')
<h1 class="page-title">Demande de devis</h1>
<p class="page-lead">Décrivez votre projet : je vous réponds par e-mail ou sur WhatsApp avec un devis. Comptez environ 5 minutes. Les champs marqués d’un astérisque sont obligatoires.</p>

@if ($errors->any())
  <p class="q-alert" role="alert">Le formulaire n’est pas parti : {{ $errors->count() === 1 ? 'un champ est à vérifier' : $errors->count().' champs sont à vérifier' }}, signalés en rouge ci-dessous.</p>
@endif

<form class="q-form" action="{{ route('quote.store') }}" method="POST">
  @csrf

  <fieldset class="q-set">
    <legend>Vos coordonnées</legend>
    <div class="q-grid">
      <div class="q-field">
        <label for="q-name">Nom complet <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-name" name="full_name" type="text" autocomplete="name" required maxlength="255" value="{{ old('full_name') }}" @error('full_name') aria-invalid="true" @enderror>
        @error('full_name')<span class="q-error">{{ $hint('full_name') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-email">E-mail <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-email" name="email" type="email" autocomplete="email" inputmode="email" required maxlength="255" value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
        @error('email')<span class="q-error">{{ $hint('email') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-phone">Téléphone ou WhatsApp <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-phone" name="phone" type="tel" autocomplete="tel" required maxlength="20" placeholder="Avec l’indicatif du pays" value="{{ old('phone') }}" @error('phone') aria-invalid="true" @enderror>
        @error('phone')<span class="q-error">{{ $hint('phone') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-company">Entreprise</label>
        <input class="cf-field" id="q-company" name="company" type="text" autocomplete="organization" maxlength="255" value="{{ old('company') }}">
      </div>
      <div class="q-field">
        <label for="q-city">Ville <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-city" name="city" type="text" autocomplete="address-level2" required maxlength="255" value="{{ old('city') }}" @error('city') aria-invalid="true" @enderror>
        @error('city')<span class="q-error">{{ $hint('city') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-country">Pays <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-country" name="country" type="text" autocomplete="country-name" required maxlength="255" value="{{ old('country') }}" @error('country') aria-invalid="true" @enderror>
        @error('country')<span class="q-error">{{ $hint('country') }}</span>@enderror
      </div>
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Le projet</legend>
    <div class="q-grid">
      <div class="q-field">
        <label for="q-type">Type de projet <span class="q-req" aria-hidden="true">*</span></label>
        <select class="cf-field" id="q-type" name="project_type" required @error('project_type') aria-invalid="true" @enderror>
          <option value="">Choisir</option>
          @foreach (\App\Models\Quote::PROJECT_TYPES as $value => $label)
            <option value="{{ $value }}" @selected(old('project_type') === $value)>{{ $value === 'refonte' ? 'Refonte d’un site existant' : $label }}</option>
          @endforeach
        </select>
        @error('project_type')<span class="q-error">{{ $hint('project_type') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-pages">Nombre de pages, à peu près</label>
        <input class="cf-field" id="q-pages" name="number_of_pages" type="number" min="1" inputmode="numeric" value="{{ old('number_of_pages') }}" @error('number_of_pages') aria-invalid="true" @enderror>
        @error('number_of_pages')<span class="q-error">{{ $hint('number_of_pages') }}</span>@enderror
      </div>
      <div class="q-field q-field--full">
        <label for="q-desc">Description <span class="q-req" aria-hidden="true">*</span></label>
        <textarea class="cf-field" id="q-desc" name="project_description" rows="5" required placeholder="À quoi servira le site ou l’application, pour qui, et ce qu’il doit permettre de faire." @error('project_description') aria-invalid="true" @enderror>{{ old('project_description') }}</textarea>
        @error('project_description')<span class="q-error">{{ $hint('project_description') }}</span>@enderror
      </div>
      <label class="q-check q-field--full"><input type="checkbox" name="has_existing_site" value="1" @checked(old('has_existing_site'))><span>J’ai déjà un site</span></label>
      <div class="q-field q-field--full">
        <label for="q-url">Adresse du site actuel</label>
        <input class="cf-field" id="q-url" name="existing_site_url" type="url" inputmode="url" placeholder="https://" value="{{ old('existing_site_url') }}" @error('existing_site_url') aria-invalid="true" @enderror>
        @error('existing_site_url')<span class="q-error">{{ $hint('existing_site_url') }}</span>@enderror
      </div>
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Fonctionnalités souhaitées</legend>
    <div class="q-checks">
      @foreach ($features as $value => $label)
        <label class="q-check"><input type="checkbox" name="features[]" value="{{ $value }}" @checked($on('features', $value))><span>{{ $label }}</span></label>
      @endforeach
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Budget et délai</legend>
    <div class="q-grid">
      <div class="q-field">
        <label for="q-budget">Budget estimé, en euros <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-budget" name="budget_range" type="number" min="100" step="50" inputmode="numeric" required value="{{ old('budget_range') }}" @error('budget_range') aria-invalid="true" @enderror>
        @error('budget_range')<span class="q-error">{{ $hint('budget_range') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-deadline">Délai souhaité <span class="q-req" aria-hidden="true">*</span></label>
        <select class="cf-field" id="q-deadline" name="deadline" required @error('deadline') aria-invalid="true" @enderror>
          <option value="">Choisir</option>
          @foreach (\App\Models\Quote::DEADLINES as $value => $label)
            <option value="{{ $value }}" @selected(old('deadline') === $value)>{{ $label }}</option>
          @endforeach
        </select>
        @error('deadline')<span class="q-error">{{ $hint('deadline') }}</span>@enderror
      </div>
    </div>
    <p class="q-sub">En plus du développement</p>
    <div class="q-checks">
      @foreach ($extras as $name => [$label, $note])
        <label class="q-check"><input type="checkbox" name="{{ $name }}" value="1" @checked(old($name))><span>{{ $label }}<small>{{ $note }}</small></span></label>
      @endforeach
    </div>
  </fieldset>

  <details class="q-set q-more" @if ($errors->hasAny(['design_preferences', 'color_preferences', 'reference_sites', 'preferred_technologies', 'target_audience', 'competitors', 'additional_info'])) open @endif>
    <summary>Préférences et précisions <span>facultatif</span><i class="bi bi-plus-lg" aria-hidden="true"></i></summary>
    <div class="q-grid">
      <div class="q-field q-field--full">
        <label for="q-style">Style souhaité</label>
        <textarea class="cf-field" id="q-style" name="design_preferences" rows="3" placeholder="Sobre, coloré, chaleureux…">{{ old('design_preferences') }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <label for="q-colors">Couleurs</label>
        <input class="cf-field" id="q-colors" name="color_preferences" type="text" placeholder="Celles de votre logo, par exemple" value="{{ old('color_preferences') }}">
      </div>
      <div class="q-field q-field--full">
        <label for="q-refs">Sites que vous aimez</label>
        <textarea class="cf-field" id="q-refs" name="reference_sites" rows="3" placeholder="Une adresse par ligne">{{ old('reference_sites') }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <span class="q-label">Technologie imposée, s’il y en a une</span>
        <div class="q-checks q-checks--3">
          @foreach ($techs as $tech)
            <label class="q-check"><input type="checkbox" name="preferred_technologies[]" value="{{ $tech }}" @checked($on('preferred_technologies', $tech))><span>{{ $tech }}</span></label>
          @endforeach
        </div>
      </div>
      <div class="q-field q-field--full">
        <label for="q-audience">Public visé</label>
        <textarea class="cf-field" id="q-audience" name="target_audience" rows="3">{{ old('target_audience') }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <label for="q-competitors">Concurrents</label>
        <textarea class="cf-field" id="q-competitors" name="competitors[]" rows="3" placeholder="Une adresse par ligne">{{ is_array(old('competitors')) ? implode("\n", old('competitors')) : '' }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <label for="q-more">Autre chose à préciser</label>
        <textarea class="cf-field" id="q-more" name="additional_info" rows="4">{{ old('additional_info') }}</textarea>
      </div>
    </div>
  </details>

  <div class="q-submit">
    <button class="btn-main" type="submit">Envoyer la demande <i class="bi bi-send" aria-hidden="true"></i></button>
    <p>Vos coordonnées servent seulement à vous répondre.</p>
  </div>
</form>
@endsection
