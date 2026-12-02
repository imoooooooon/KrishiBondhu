<?php

namespace Tests\Feature\Negotiations;

use App\Models\PriceOffer;
use App\Models\Role;
use App\Models\User;
use App\Services\NegotiationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F3 spec §14, §17 T17: "My negotiations". Both sides of every thread for this account, accurate "Your turn" and
 * "Completed" tabs, stable newest-first order, 12 per page, nothing from other accounts, and a bounded number of
 * queries however many cards are on the page.
 */
class InboxTest extends TestCase
{
    use NegotiationHelpers, RefreshDatabase;

    public function test_t17_one_account_buying_and_selling_sees_both_sides_with_accurate_tabs(): void
    {
        // Nasrin is a farmer AND a buyer: she sells one lot and buys on another farmer's lot and on a supply.
        $nasrin = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $other = $this->farmer();
        $seller = $this->seller();

        $selling = $this->open($this->buyer(), $this->cropLot($nasrin, ['crop_name' => 'Nasrin onion']), '100', '35'); // waits for Nasrin
        $buying = $this->open($nasrin, $this->cropLot($other, ['crop_name' => 'Other potato']), '100', '35');           // waits for the other farmer
        $supply = $this->open($nasrin, $this->supply($seller, ['name' => 'Seller compost']), '20', '420');
        $this->reply($seller, $supply, 'counter', ['unit_price' => '440']);                                               // waits for Nasrin
        $done = $this->open($nasrin, $this->cropLot($other, ['crop_name' => 'Done chilli']), '100', '35');
        $this->reply($other, $done, 'reject');
        $unrelated = $this->open($this->buyer(), $this->cropLot($other, ['crop_name' => 'Someone else rice']), '100', '35');

        $this->actingAs($nasrin)->get(route('negotiations.index'))->assertOk()
            ->assertSeeInOrder(['Done chilli', 'Seller compost', 'Other potato', 'Nasrin onion'])
            ->assertSee('You are selling')->assertSee('You are buying')->assertSee('Your turn (2)')
            ->assertDontSee('Someone else rice');
        $this->actingAs($nasrin)->get(route('negotiations.index', ['filter' => 'your-turn']))
            ->assertSee('Nasrin onion')->assertSee('Seller compost')->assertDontSee('Other potato')->assertDontSee('Done chilli');
        $this->actingAs($nasrin)->get(route('negotiations.index', ['filter' => 'completed']))
            ->assertSee('Done chilli')->assertDontSee('Nasrin onion');
        $this->actingAs($nasrin)->get(route('negotiations.index', ['filter' => 'nonsense']))->assertOk()->assertSee('Nasrin onion');

        $this->actingAs($nasrin)->get(route('dashboard'))->assertSee('2 negotiations are waiting for your answer.');
        $this->assertNotNull($unrelated->id);
        $this->assertNotNull($selling->id);
        $this->assertNotNull($buying->id);
    }

    public function test_t17_pages_are_stable_and_queries_do_not_grow_per_card(): void
    {
        $buyer = $this->buyer();
        $farmer = $this->farmer();
        $this->open($buyer, $this->cropLot($farmer, ['crop_name' => 'Lot 1']));

        DB::enableQueryLog();
        $this->actingAs($buyer)->get(route('negotiations.index'))->assertOk();
        $one = count(DB::getQueryLog());

        // Through the service, not the form: the form allows 10 new offers a minute (tested in OpenOfferTest).
        for ($i = 2; $i <= 14; $i++) {
            app(NegotiationService::class)->open($buyer, $this->cropLot($farmer, ['crop_name' => 'Lot '.$i]), '100', '35', (string) Str::uuid());
        }
        // Same updated_at for several threads: the id breaks the tie, so the order never changes between loads.
        PriceOffer::query()->update(['updated_at' => now()]);

        DB::flushQueryLog();
        $page1 = $this->actingAs($buyer)->get(route('negotiations.index'))->assertOk();
        $twelve = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($one, $twelve, 'twelve cards cost the same queries as one');
        $page1->assertSee('14 negotiations')->assertSeeInOrder(['Lot 14', 'Lot 13', 'Lot 3'])->assertDontSee('Lot 2 ·');
        $this->actingAs($buyer)->get(route('negotiations.index', ['page' => 2]))->assertSeeInOrder(['Lot 2', 'Lot 1'])->assertDontSee('Lot 3 ·');
    }
}
