@extends('layouts.page')
@section('title', 'Demande envoyée')
@section('robots', 'noindex, follow')
@section('page-class', 'page--center')

@section('content')
<h1 class="page-title">Demande envoyée</h1>
<p class="page-lead">Merci. J’ai bien reçu votre demande de devis : je l’étudie et je vous réponds par e-mail ou sur WhatsApp. Pour une question urgente, écrivez-moi directement.</p>
<div class="q-submit q-submit--center">
  <a class="btn-main" href="{{ url('/') }}">Retour à l’accueil</a>
  <a class="btn-line" href="https://wa.me/237690383299" rel="noopener"><i class="bi bi-whatsapp" aria-hidden="true"></i> Écrire sur WhatsApp</a>
</div>
@endsection
