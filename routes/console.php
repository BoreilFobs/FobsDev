<?php

use App\Models\Contact;
use App\Services\MessageFilter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('contacts:sort', function () {
    $this->info('Tri des messages (une recherche DNS par domaine, cela prend une minute)…');
    Contact::orderBy('id')->each(function (Contact $contact) {
        $contact->timestamps = false;
        $contact->update(['flags' => MessageFilter::flags($contact->name, $contact->email, $contact->subject, $contact->message, $contact->id) ?: null]);
    });
    $this->info(Contact::important()->count().' importants, '.Contact::other()->count().' non importants.');
})->purpose('Sort every contact message into important and non important');
