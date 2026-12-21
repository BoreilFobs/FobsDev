@extends('layouts.page')
@section('title', 'Demande de devis')
@section('description', 'Décrivez votre projet de site ou d’application à Boreil Fobasso pour recevoir un devis.')

@use('App\Models\Quote')
@php
    // Field names and values are the ones QuoteController@store validates and the dashboard reads.
    $types = ['site_web' => 'Présenter votre activité, vos services et vos contacts.', 'e_commerce' => 'Vendre des produits avec un panier et le paiement.', 'application_web' => 'Un outil ou une plateforme où des personnes se connectent.', 'application_mobile' => 'Une application à installer sur Android ou iPhone.', 'refonte' => 'Moderniser ou refaire un site qui existe déjà.', 'autre' => 'Vous le décrivez plus bas.'];
    $goals = Quote::GOALS;
    $euros = ['moins_100k' => 'moins de 150 €', '100k_250k' => '150 à 380 €', '250k_500k' => '380 à 760 €', '500k_1m' => '760 à 1 520 €', 'plus_1m' => 'plus de 1 520 €'];
    $budgets = array_merge(Quote::BUDGETS, ['conseil' => 'Je ne sais pas encore, conseillez-moi']);
    $content = [
        'need_content_writing' => ['Les textes du site', 'Je les fournis', 'Il faut les écrire'],
        'need_photos' => ['Les photos', 'J’ai mes photos', 'Il faut en trouver ou en faire'],
        'need_logo_design' => ['Le logo', 'J’ai un logo', 'Il faut le créer'],
        'need_hosting' => ['Le nom de domaine et l’hébergement', 'Je les ai déjà', 'Il faut les prendre'],
    ];
    $maintenance = ['client' => 'Je ferai les mises à jour moi-même', 'fobs' => 'Je veux que vous vous en occupiez chaque mois', 'a_voir' => 'Je ne sais pas encore'];
    $techs = ['WordPress', 'Laravel', 'React', 'Vue.js', 'Flutter', 'Shopify'];
    $for = fn (string $field) => implode(' ', Quote::ONLY_FOR[$field]);
    $on = fn (string $name, string $value) => in_array($value, (array) old($name, []), true);
    $hint = fn (string $name) => [
        'email' => 'Adresse e-mail invalide.',
        'project_type' => 'Choisissez le type de projet.',
        'goal' => 'Choisissez l’objectif principal.',
        'products' => 'Indiquez combien de produits vous allez vendre.',
        'payments' => 'Choisissez au moins un moyen de paiement.',
        'platforms' => 'Choisissez Android, iPhone ou les deux.',
        'user_roles' => 'Dites qui va se connecter à l’application.',
        'existing_site_url' => 'Indiquez l’adresse du site actuel, par exemple www.monsite.cm',
        'site_issues' => 'Dites ce qui ne va plus avec le site actuel.',
        'number_of_pages' => 'Un nombre entier, 1 ou plus.',
        'budget' => 'Choisissez une fourchette, ou « conseillez-moi ».',
        'maintenance' => 'Choisissez une réponse.',
    ][$name] ?? (str_starts_with($name, 'need_') ? 'Choisissez une réponse.' : 'Ce champ est obligatoire.');
@endphp

@section('content')
<h1 class="page-title">Demande de devis</h1>
<p class="page-lead">Décrivez votre projet : je vous réponds par e-mail ou sur WhatsApp avec un devis. Comptez environ 5 minutes. Les champs marqués d’un astérisque sont obligatoires.</p>

@if ($errors->any())
  <p class="q-alert" role="alert">Le formulaire n’est pas parti : {{ $errors->count() === 1 ? 'une réponse est à vérifier' : $errors->count().' réponses sont à vérifier' }}, signalées en rouge ci-dessous.</p>
@endif

<form class="q-form" action="{{ route('quote.store') }}" method="POST">
  @csrf

  <fieldset class="q-set">
    <legend>Vous</legend>
    <div class="q-grid">
      <div class="q-field">
        <label for="q-name">Nom complet <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-name" name="full_name" type="text" autocomplete="name" required maxlength="255" value="{{ old('full_name') }}" @error('full_name') aria-invalid="true" @enderror>
        @error('full_name')<span class="q-error">{{ $hint('full_name') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-company">Entreprise ou organisation</label>
        <input class="cf-field" id="q-company" name="company" type="text" autocomplete="organization" maxlength="255" value="{{ old('company') }}">
      </div>
      <div class="q-field q-field--full">
        <label for="q-activity">Votre activité, en une phrase <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-activity" name="activity" type="text" required maxlength="255" aria-describedby="q-activity-note" value="{{ old('activity') }}" @error('activity') aria-invalid="true" @enderror>
        <span class="q-note" id="q-activity-note">Par exemple : restaurant de cuisine camerounaise, 2 salles, livraison à domicile.</span>
        @error('activity')<span class="q-error">{{ $hint('activity') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-email">E-mail <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-email" name="email" type="email" autocomplete="email" inputmode="email" required maxlength="255" value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
        @error('email')<span class="q-error">{{ $hint('email') }}</span>@enderror
      </div>
      <div class="q-field">
        <label for="q-phone">Téléphone, WhatsApp de préférence <span class="q-req" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-phone" name="phone" type="tel" autocomplete="tel" required maxlength="20" placeholder="Avec l’indicatif du pays" value="{{ old('phone') }}" @error('phone') aria-invalid="true" @enderror>
        @error('phone')<span class="q-error">{{ $hint('phone') }}</span>@enderror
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

    <div class="q-field" role="radiogroup" aria-labelledby="q-type-label">
      <span class="q-label" id="q-type-label">Ce qu’il faut créer <span class="q-req" aria-hidden="true">*</span></span>
      <div class="q-cards">
        @foreach ($types as $value => $note)
          <label class="q-check q-card"><input type="radio" id="t-{{ $value }}" name="project_type" value="{{ $value }}" required @checked(old('project_type') === $value)><span>{{ Quote::PROJECT_TYPES[$value] }}<small>{{ $note }}</small></span></label>
        @endforeach
      </div>
      @error('project_type')<span class="q-error">{{ $hint('project_type') }}</span>@enderror
    </div>

    <div class="q-field" role="radiogroup" aria-labelledby="q-goal-label">
      <span class="q-label" id="q-goal-label">L’objectif principal, un seul <span class="q-req" aria-hidden="true">*</span></span>
      <div class="q-checks">
        @foreach ($goals as $value => $label)
          <label class="q-check"><input type="radio" name="goal" value="{{ $value }}" required @checked(old('goal') === $value)><span>{{ $label }}</span></label>
        @endforeach
      </div>
      @error('goal')<span class="q-error">{{ $hint('goal') }}</span>@enderror
    </div>

    <div class="q-grid">
      <div class="q-field q-field--full">
        <label for="q-audience">Qui va l’utiliser ? <span class="q-req" aria-hidden="true">*</span></label>
        <textarea class="cf-field" id="q-audience" name="target_audience" rows="3" required maxlength="2000" placeholder="Par exemple : des familles de Douala qui commandent des repas pour leurs fêtes" @error('target_audience') aria-invalid="true" @enderror>{{ old('target_audience') }}</textarea>
        @error('target_audience')<span class="q-error">{{ $hint('target_audience') }}</span>@enderror
      </div>
      <div class="q-field q-field--full">
        <label for="q-desc">Ce que le site ou l’application doit permettre de faire <span class="q-req" aria-hidden="true">*</span></label>
        <textarea class="cf-field" id="q-desc" name="project_description" rows="5" required maxlength="5000" placeholder="Ce qu’un visiteur doit pouvoir y faire, et ce qui compte le plus pour vous. Si vous connaissez déjà les pages ou les étapes, listez-les." @error('project_description') aria-invalid="true" @enderror>{{ old('project_description') }}</textarea>
        @error('project_description')<span class="q-error">{{ $hint('project_description') }}</span>@enderror
      </div>

      <div class="q-field" data-for="{{ $for('number_of_pages') }}">
        <label for="q-pages">Nombre de pages, à peu près</label>
        <input class="cf-field" id="q-pages" name="number_of_pages" type="number" min="1" max="500" inputmode="numeric" value="{{ old('number_of_pages') }}" @error('number_of_pages') aria-invalid="true" @enderror>
        <span class="q-note">Accueil, Services, À propos et Contact font 4 pages.</span>
        @error('number_of_pages')<span class="q-error">{{ $hint('number_of_pages') }}</span>@enderror
      </div>

      <div class="q-field q-field--full" data-for="{{ $for('products') }}" role="radiogroup" aria-labelledby="q-products-label">
        <span class="q-label" id="q-products-label">Boutique : combien de produits à vendre ? <span class="q-req" aria-hidden="true">*</span></span>
        <div class="q-row">
          @foreach (Quote::PRODUCTS as $value => $label)
            <label class="q-check"><input type="radio" name="products" value="{{ $value }}" @checked(old('products') === $value)><span>{{ $label }}</span></label>
          @endforeach
        </div>
        @error('products')<span class="q-error">{{ $hint('products') }}</span>@enderror
      </div>
      <div class="q-field q-field--full" data-for="{{ $for('payments') }}" role="group" aria-labelledby="q-payments-label">
        <span class="q-label" id="q-payments-label">Boutique : comment vos clients paieront-ils ? <span class="q-req" aria-hidden="true">*</span></span>
        <div class="q-row">
          @foreach (Quote::PAYMENTS as $value => $label)
            <label class="q-check"><input type="checkbox" name="payments[]" value="{{ $value }}" @checked($on('payments', $value))><span>{{ $label }}</span></label>
          @endforeach
        </div>
        @error('payments')<span class="q-error">{{ $hint('payments') }}</span>@enderror
      </div>

      <div class="q-field q-field--full" data-for="{{ $for('platforms') }}" role="radiogroup" aria-labelledby="q-platforms-label">
        <span class="q-label" id="q-platforms-label">Application mobile : sur quels téléphones ? <span class="q-req" aria-hidden="true">*</span></span>
        <div class="q-row">
          @foreach (Quote::PLATFORMS as $value => $label)
            <label class="q-check"><input type="radio" name="platforms" value="{{ $value }}" @checked(old('platforms') === $value)><span>{{ $label }}</span></label>
          @endforeach
        </div>
        @error('platforms')<span class="q-error">{{ $hint('platforms') }}</span>@enderror
      </div>
      <div class="q-field q-field--full" data-for="{{ $for('user_roles') }}">
        <label for="q-roles">Application : qui va se connecter, et pour faire quoi ? <span class="q-req" aria-hidden="true">*</span></label>
        <textarea class="cf-field" id="q-roles" name="user_roles" rows="3" maxlength="2000" placeholder="Par exemple : les clients passent commande, les livreurs voient leurs courses, moi je gère tout" @error('user_roles') aria-invalid="true" @enderror>{{ old('user_roles') }}</textarea>
        @error('user_roles')<span class="q-error">{{ $hint('user_roles') }}</span>@enderror
      </div>

      <div class="q-field q-field--full" data-for="site_web e_commerce application_web application_mobile autre">
        <label class="q-check"><input type="checkbox" id="q-has-site" name="has_existing_site" value="1" @checked(old('has_existing_site'))><span>J’ai déjà un site</span></label>
      </div>
      <div class="q-field q-field--full" data-for="refonte has_site">
        <label for="q-url">Adresse du site actuel <span class="q-req q-req--refonte" aria-hidden="true">*</span></label>
        <input class="cf-field" id="q-url" name="existing_site_url" type="text" inputmode="url" autocomplete="url" maxlength="255" placeholder="www.monsite.cm" value="{{ old('existing_site_url') }}" @error('existing_site_url') aria-invalid="true" @enderror>
        @error('existing_site_url')<span class="q-error">{{ $hint('existing_site_url') }}</span>@enderror
      </div>
      <div class="q-field q-field--full" data-for="{{ $for('site_issues') }}">
        <label for="q-issues">Refonte : ce qui ne va plus avec le site actuel <span class="q-req" aria-hidden="true">*</span></label>
        <textarea class="cf-field" id="q-issues" name="site_issues" rows="3" maxlength="2000" placeholder="Par exemple : il est lent, mal affiché sur téléphone, et je ne peux pas modifier les prix" @error('site_issues') aria-invalid="true" @enderror>{{ old('site_issues') }}</textarea>
        @error('site_issues')<span class="q-error">{{ $hint('site_issues') }}</span>@enderror
      </div>
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Fonctionnalités</legend>
    <p class="q-note">Cochez seulement ce qu’il faut au lancement : le reste pourra venir après.</p>
    <div class="q-checks">
      @foreach (Quote::FEATURES as $value => $label)
        <label class="q-check"><input type="checkbox" name="features[]" value="{{ $value }}" @checked($on('features', $value))><span>{{ $label }}</span></label>
      @endforeach
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Ce qui est déjà prêt</legend>
    @foreach ($content as $name => [$label, $ready, $todo])
      <div class="q-pair" role="radiogroup" aria-labelledby="q-{{ $name }}">
        <span class="q-label" id="q-{{ $name }}">{{ $label }} <span class="q-req" aria-hidden="true">*</span></span>
        <div class="q-row">
          <label class="q-check"><input type="radio" name="{{ $name }}" value="0" required @checked(old($name) === '0')><span>{{ $ready }}</span></label>
          <label class="q-check"><input type="radio" name="{{ $name }}" value="1" @checked(old($name) === '1')><span>{{ $todo }}</span></label>
        </div>
        @error($name)<span class="q-error">{{ $hint($name) }}</span>@enderror
      </div>
    @endforeach
    <div class="q-pair" role="radiogroup" aria-labelledby="q-maintenance">
      <span class="q-label" id="q-maintenance">Après la mise en ligne <span class="q-req" aria-hidden="true">*</span></span>
      <div class="q-row">
        @foreach ($maintenance as $value => $label)
          <label class="q-check"><input type="radio" name="maintenance" value="{{ $value }}" required @checked(old('maintenance') === $value)><span>{{ $label }}</span></label>
        @endforeach
      </div>
      @error('maintenance')<span class="q-error">{{ $hint('maintenance') }}</span>@enderror
    </div>
  </fieldset>

  <fieldset class="q-set">
    <legend>Budget et délai</legend>
    <div class="q-field" role="radiogroup" aria-labelledby="q-budget-label">
      <span class="q-label" id="q-budget-label">Votre budget <span class="q-req" aria-hidden="true">*</span></span>
      <p class="q-note">Pour repère, un site vitrine commence à 100 000 FCFA et une boutique en ligne à 250 000 FCFA.</p>
      <div class="q-checks">
        @foreach ($budgets as $value => $label)
          <label class="q-check"><input type="radio" name="budget" value="{{ $value }}" required @checked(old('budget') === $value)><span>{{ $label }}@isset($euros[$value])<small>{{ $euros[$value] }}</small>@endisset</span></label>
        @endforeach
      </div>
      @error('budget')<span class="q-error">{{ $hint('budget') }}</span>@enderror
    </div>
    <div class="q-grid">
      <div class="q-field">
        <label for="q-deadline">Pour quand ? <span class="q-req" aria-hidden="true">*</span></label>
        <select class="cf-field" id="q-deadline" name="deadline" required @error('deadline') aria-invalid="true" @enderror>
          <option value="">Choisir</option>
          @foreach (Quote::DEADLINES as $value => $label)
            <option value="{{ $value }}" @selected(old('deadline') === $value)>{{ $value === 'flexible' ? 'Pas de date précise' : 'Dans '.$label }}</option>
          @endforeach
        </select>
        @error('deadline')<span class="q-error">{{ $hint('deadline') }}</span>@enderror
      </div>
    </div>
  </fieldset>

  <details class="q-set q-more" @if ($errors->hasAny(['design_preferences', 'color_preferences', 'reference_sites', 'preferred_technologies', 'competitors', 'additional_info'])) open @endif>
    <summary>Goûts et précisions <span>facultatif</span><i class="bi bi-plus-lg" aria-hidden="true"></i></summary>
    <div class="q-grid">
      <div class="q-field q-field--full">
        <label for="q-refs">Des sites que vous aimez, et pourquoi</label>
        <textarea class="cf-field" id="q-refs" name="reference_sites" rows="3" placeholder="Une adresse par ligne, avec ce qui vous plaît">{{ old('reference_sites') }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <label for="q-style">Style souhaité</label>
        <textarea class="cf-field" id="q-style" name="design_preferences" rows="3" placeholder="Sobre, coloré, chaleureux…">{{ old('design_preferences') }}</textarea>
      </div>
      <div class="q-field q-field--full">
        <label for="q-colors">Couleurs</label>
        <input class="cf-field" id="q-colors" name="color_preferences" type="text" maxlength="255" placeholder="Celles de votre logo, par exemple" value="{{ old('color_preferences') }}">
      </div>
      <div class="q-field q-field--full">
        <label for="q-competitors">Concurrents</label>
        <textarea class="cf-field" id="q-competitors" name="competitors[]" rows="3" placeholder="Une adresse par ligne">{{ is_array(old('competitors')) ? implode("\n", old('competitors')) : '' }}</textarea>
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
        <label for="q-more">Autre chose à savoir</label>
        <textarea class="cf-field" id="q-more" name="additional_info" rows="3" placeholder="Une date à respecter (ouverture, événement), une contrainte, un outil à relier…">{{ old('additional_info') }}</textarea>
      </div>
    </div>
  </details>

  <div class="q-submit">
    <button class="btn-main" type="submit">Envoyer la demande <i class="bi bi-send" aria-hidden="true"></i></button>
    <p>Vos coordonnées servent seulement à vous répondre.</p>
  </div>
</form>
@endsection
