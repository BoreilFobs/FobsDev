<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Services\FirebaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Needs network access: the e-mail rule looks up the domain's DNS records. */
class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $fields, int $secondsOnPage = 30)
    {
        return $this->postJson('/contact', $fields + [
            'name' => 'Aïcha Nkongo',
            'email' => 'aicha.nkongo@gmail.com',
            'subject' => 'Site pour mon restaurant',
            'message' => 'Bonjour, je voudrais un site pour mon restaurant à Douala, avec le menu et les réservations. Quel serait le délai ?',
            't' => encrypt((string) (time() - $secondsOnPage), false),
        ]);
    }

    public function test_a_real_message_is_important_and_notifies(): void
    {
        $this->mock(FirebaseService::class)->shouldReceive('notifyNewContact')->once();

        $this->send([])->assertOk();

        $this->assertSame(1, Contact::important()->count());
    }

    public function test_bots_are_dropped_without_a_trace(): void
    {
        $this->mock(FirebaseService::class)->shouldNotReceive('notifyNewContact');

        $this->send([], secondsOnPage: 0)->assertOk();          // posted the second the page loaded
        $this->send(['website' => 'Test'])->assertOk();         // filled the hidden field
        $this->send(['t' => 'forged'])->assertOk();             // no valid time stamp

        $this->assertSame(0, Contact::count());
    }

    public function test_junk_is_kept_but_not_important(): void
    {
        $this->mock(FirebaseService::class)->shouldNotReceive('notifyNewContact');

        $this->send(['name' => 'Test', 'subject' => 'Test', 'message' => 'Test'])->assertOk();
        $this->send(['subject' => 'Act fast', 'message' => 'THE $27,000,000 JACKPOT IS CALLING YOUR NAME https://telegra.ph/win'])->assertOk();

        $this->assertSame(0, Contact::important()->count());
        $this->assertSame(['test'], Contact::first()->flags);
        $this->assertContains('money', Contact::latest('id')->first()->flags);
    }

    public function test_real_client_wordings_stay_important(): void
    {
        $messages = [
            ['Refonte du site', 'Voici notre site actuel : https://www.monresto.cm et notre page https://facebook.com/monresto. Pouvez-vous le refaire ?'],
            ['SEO', 'Do you offer SEO services for a small business website? Our budget is $5,000.'],
            ['Appli crypto', 'Nous voulons une application mobile pour suivre des portefeuilles crypto et bitcoin. Êtes-vous disponible ?'],
            ['Mission Laravel', 'Hi Boreil, we need a Laravel developer for a three-month contract with funding already secured. Are you available?'],
            ['Formation', 'Bonjour, je souhaite suivre une formation en développement web. Quels sont vos tarifs ?'],
        ];

        foreach ($messages as [$subject, $message]) {
            $this->assertSame([], \App\Services\MessageFilter::flags('Paul Mbarga', 'paul.mbarga@gmail.com', $subject, $message), $subject);
        }
    }

    public function test_an_address_that_cannot_receive_mail_is_refused(): void
    {
        $this->mock(FirebaseService::class)->shouldNotReceive('notifyNewContact');

        $this->send(['email' => 'aicha@no-such-domain.invalid'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, Contact::count());
    }
}
