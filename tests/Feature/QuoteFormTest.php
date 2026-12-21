<?php

namespace Tests\Feature;

use App\Models\Quote;
use App\Services\FirebaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteFormTest extends TestCase
{
    use RefreshDatabase;

    private function answers(array $changes = []): array
    {
        return array_merge([
            'full_name' => 'Awa Ngono', 'email' => 'awa@exemple.cm', 'phone' => '+237 677 00 00 01', 'company' => 'Chez Awa',
            'city' => 'Douala', 'country' => 'Cameroun', 'activity' => 'Traiteur pour mariages et fêtes',
            'project_type' => 'e_commerce', 'goal' => 'vente', 'target_audience' => 'Les familles de Douala',
            'project_description' => 'Commander des plateaux en ligne et payer avant la livraison.',
            'products' => '20_100', 'payments' => ['mobile_money', 'livraison'],
            'need_content_writing' => '0', 'need_photos' => '1', 'need_logo_design' => '0', 'need_hosting' => '1',
            'maintenance' => 'fobs', 'budget' => '250k_500k', 'deadline' => '1_mois',
        ], $changes);
    }

    public function test_the_form_shows_every_question(): void
    {
        $this->mock(FirebaseService::class);

        $this->get('/devis')->assertOk()
            ->assertSee('Votre activité, en une phrase')
            ->assertSee('L’objectif principal, un seul')
            ->assertSee('Boutique : combien de produits à vendre')
            ->assertSee('Application mobile : sur quels téléphones')
            ->assertSee('Refonte : ce qui ne va plus avec le site actuel')
            ->assertSee('Ce qui est déjà prêt')
            ->assertSee(Quote::BUDGETS['100k_250k']);
    }

    public function test_a_shop_request_keeps_its_answers_and_drops_those_of_other_types(): void
    {
        $this->mock(FirebaseService::class)->shouldReceive('notifyNewQuote')->once();

        // platforms and pages were filled while another type was picked
        $this->post('/devis', $this->answers(['platforms' => 'android', 'number_of_pages' => 6, 'user_roles' => 'Moi']))
            ->assertSessionHasNoErrors()->assertRedirect(route('quote.success'));

        $quote = Quote::sole();
        $this->assertSame('Traiteur pour mariages et fêtes', $quote->activity);
        $this->assertSame('20_100', $quote->products);
        $this->assertSame(['mobile_money', 'livraison'], $quote->payments);
        $this->assertNull($quote->platforms);
        $this->assertNull($quote->number_of_pages);
        $this->assertNull($quote->user_roles);
        $this->assertFalse($quote->need_content_writing);
        $this->assertTrue($quote->need_photos);
        $this->assertSame(Quote::BUDGETS['250k_500k'], $quote->budget_label);

        $this->actingAs(\App\Models\User::factory()->create())
            ->get(route('dashboard.quotes.show', $quote))->assertOk()
            ->assertSee('Traiteur pour mariages et fêtes')
            ->assertSee('Mobile Money (Orange Money, MTN MoMo)')
            ->assertSee('À trouver ou à faire')
            ->assertSee(Quote::BUDGETS['250k_500k']);
    }

    public function test_each_type_asks_its_own_questions(): void
    {
        $this->mock(FirebaseService::class);

        $this->post('/devis', $this->answers(['products' => null, 'payments' => null]))
            ->assertSessionHasErrors(['products', 'payments']);
        $this->post('/devis', $this->answers(['project_type' => 'application_mobile']))
            ->assertSessionHasErrors(['platforms', 'user_roles'])->assertSessionDoesntHaveErrors(['products']);
        $this->post('/devis', $this->answers(['project_type' => 'refonte']))
            ->assertSessionHasErrors(['existing_site_url', 'site_issues']);
        $this->post('/devis', $this->answers(['need_photos' => null, 'budget' => '300000', 'goal' => null]))
            ->assertSessionHasErrors(['need_photos', 'budget', 'goal']);
        $this->assertSame(0, Quote::count());
    }

    public function test_a_redesign_takes_the_address_as_people_write_it(): void
    {
        $this->mock(FirebaseService::class)->shouldReceive('notifyNewQuote')->once();

        $this->post('/devis', $this->answers(['project_type' => 'refonte', 'goal' => 'contacts', 'existing_site_url' => 'www.chezawa.cm', 'site_issues' => 'Illisible sur téléphone', 'number_of_pages' => 5]))
            ->assertSessionHasNoErrors();

        $quote = Quote::sole();
        $this->assertTrue($quote->has_existing_site);
        $this->assertSame('https://www.chezawa.cm', $quote->existing_site_url);
        $this->assertSame(5, $quote->number_of_pages);
        $this->assertNull($quote->products);
    }
}
