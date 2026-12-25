<?php

namespace Tests\Feature\MarketPrices;

use App\Models\MarketPrice;
use App\Models\Role;
use App\View\Components\Ui\BanglaVoiceControls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BanglaVoiceTest extends TestCase
{
    use MarketPriceHelpers, RefreshDatabase;

    public function test_voice_is_for_signed_in_users_and_preserves_the_page_language(): void
    {
        $url = route('market-prices.index');
        $this->get($url)->assertOk()->assertDontSee('data-price-voice')->assertDontSee('market-voice.js')->assertDontSee('id="voice-command"', false)
            ->assertSee('name="item"', false);

        $buyer = $this->userWith(Role::BUYER);
        foreach (['en' => 'Bangla voice assistant', 'bn' => 'কণ্ঠস্বর সহকারী'] as $locale => $label) {
            $buyer->locale = $locale;
            $this->actingAs($buyer)->get($url)->assertOk()->assertSee('market-voice.js')
                ->assertSee('id="voice-command"', false)
                ->assertSee($locale === 'bn' ? 'বাংলায় নির্দেশ দিন' : 'Bangla command')
                ->assertSee($label)->assertSee('আলু')->assertSee($locale === 'bn' ? 'দাম দেখুন' : 'Show prices');
        }
    }

    public function test_signed_in_users_can_start_a_price_lookup_away_from_the_price_board(): void
    {
        $this->actingAs($this->userWith(Role::BUYER))->get(route('jobs.index'))
            ->assertOk()->assertSee('data-launch')->assertSee('market-voice.css')
            ->assertSee('data-movable')->assertSee('js/voice-move.js')
            ->assertSee('data-search="'.route('market-prices.index').'"', false)
            ->assertSee('data-readings="[]"', false)->assertDontSee('data-market-filters');
    }

    public function test_the_assistant_knows_every_product_and_no_spoken_name_means_two_products(): void
    {
        $this->actingAs($this->userWith(Role::BUYER));
        $products = (new BanglaVoiceControls([]))->products;

        $this->assertSame(MarketPrice::itemCodes(), array_keys($products));
        $spoken = collect($products)->flatMap(fn (array $product) => [$product['name'], ...$product['spoken']]);
        $this->assertSame([], $spoken->duplicates()->all());
        $this->assertContains('ব্রয়লার', $products['chicken_broiler']['spoken']);
    }

    public function test_service_shortcuts_follow_farm_job_permissions(): void
    {
        $this->actingAs($this->userWith(Role::WORKER))->get(route('jobs.index'))
            ->assertOk()->assertDontSee('data-action="post"', false)
            ->assertSee('data-action="vets" href="'.route('vets.index').'"', false)
            ->assertSee('data-action="jobs" href="'.route('jobs.index').'"', false);

        $this->actingAs($this->userWith(Role::FARMER))->get(route('jobs.index'))
            ->assertOk()->assertSee('data-action="post" href="'.route('farmer.jobs.create').'#voice-job"', false);
    }

    public function test_playback_uses_only_filtered_current_observations_with_their_market_unit_and_type(): void
    {
        $market = $this->kawranBazar();
        $prices = MarketPrice::factory()->for($market);
        $prices->create(['unit_price' => '35.05']);
        $prices->create(['price_date' => $this->daysFromToday(-1), 'unit_price' => '78.00']);
        $prices->create(['item_code' => 'onion', 'unit_price' => '93.00']);
        $prices->estimate()->create(['unit_price' => '45.00']);

        $this->actingAs($this->userWith(Role::BUYER))
            ->get(route('market-prices.index', ['item' => 'potato']))
            ->assertOk()->assertSee($market->name_bn.'। আলু। খুচরা দাম প্রতি কেজি 35 টাকা 5 পয়সা।')
            ->assertDontSee('78 টাকা')->assertDontSee('93 টাকা')->assertDontSee('45 টাকা');

        $this->get(route('market-prices.index', ['item' => 'garlic']))
            ->assertOk()->assertSee('data-readings="[]"', false);
    }
}
