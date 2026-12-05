<?php

namespace Tests\Feature\Negotiations;

use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F3 spec §9, §13, §17 T03, T04, T08, T09: opening a negotiation from a crop or farm-supply page. Quantity and
 * price bounds (inclusive), the private minimum never leaking, who may offer, retries and one open thread per buyer.
 */
class OpenOfferTest extends TestCase
{
    use NegotiationHelpers, RefreshDatabase;

    /** @return array<string, array{string, ?string}> quantity => error field (null = accepted). Lot: 400 kg, from 50 kg. */
    public static function cropQuantities(): array
    {
        return [
            'just below the threshold' => ['49.999', 'quantity'],
            'exactly the threshold' => ['50', null],
            'a fractional kg amount' => ['50.125', null],
            'exactly the stock' => ['400', null],
            'above the stock' => ['400.001', 'quantity'],
            'too many decimals' => ['60.0001', 'quantity'],
            'Bangla digits' => ['১০০', null],
            'a comma' => ['1,000', 'quantity'],
            'zero' => ['0', 'quantity'],
        ];
    }

    #[DataProvider('cropQuantities')]
    public function test_t03_crop_quantity_bounds_are_inclusive(string $quantity, ?string $errorField): void
    {
        $lot = $this->cropLot();
        $response = $this->sendOffer($this->buyer(), $lot, $quantity, '35');

        if ($errorField) {
            $response->assertSessionHasErrors($errorField);
            $this->assertSame(0, PriceOffer::count());
        } else {
            $response->assertSessionHasNoErrors();
            $this->assertSame(1, PriceOffer::count());
        }
    }

    public function test_t03_counted_units_need_whole_numbers_on_both_catalogs(): void
    {
        $pieces = $this->cropLot(null, ['unit_code' => 'piece', 'quantity' => '300']);
        $this->sendOffer($this->buyer(), $pieces, '60.5', '35')->assertSessionHasErrors('quantity');
        $this->sendOffer($this->buyer(), $pieces, '60', '35')->assertSessionHasNoErrors();

        $bags = $this->supply(); // 60 bags, from 10
        $this->sendOffer($this->buyer(), $bags, '10.5', '420')->assertSessionHasErrors('quantity');
        $this->sendOffer($this->buyer(), $bags, '9', '420')->assertSessionHasErrors(['quantity' => 'Bulk offers start at 10 bag.']);
        $this->sendOffer($this->buyer(), $bags, '61', '420')->assertSessionHasErrors('quantity');
        $this->sendOffer($this->buyer(), $bags, '60', '420')->assertSessionHasNoErrors();
    }

    /** @return array<string, array{string, bool}> price => accepted? Lot: ৳40 listed, private minimum ৳32. */
    public static function cropPrices(): array
    {
        return [
            '0.01 below the private minimum' => ['31.99', false],
            'exactly the private minimum' => ['32', true],
            'exactly the listed price' => ['40.00', true],
            '0.01 above the listed price' => ['40.01', false],
        ];
    }

    #[DataProvider('cropPrices')]
    public function test_t04_price_bounds_are_inclusive(string $price, bool $accepted): void
    {
        $lot = $this->cropLot();
        $response = $this->sendOffer($this->buyer(), $lot, '100', $price);

        $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('unit_price');
        $this->assertSame($accepted ? 1 : 0, PriceOffer::count());
    }

    public function test_t04_the_private_minimum_never_reaches_the_buyer(): void
    {
        $lot = $this->cropLot(null, ['price_per_unit' => '40.00']);
        $lot->forceFill(['bulk_min_unit_price' => '31.37'])->save();
        $buyer = $this->buyer();

        // Below the minimum: one fixed sentence, whatever the amount, with no number in it.
        foreach (['31.36', '1', '20'] as $price) {
            $this->sendOffer($buyer, $lot, '100', $price)->assertSessionHasErrors(['unit_price' => 'This offer cannot be submitted. Try a different unit price.']);
        }
        // Above the listed price: the PUBLIC price may be named.
        $this->sendOffer($buyer, $lot, '100', '41')->assertSessionHasErrors(['unit_price' => 'Enter a price at or below the listed price of ৳40 per kg.']);

        $page = $this->actingAs($buyer)->get(route('marketplace.show', $lot))->assertOk();
        $page->assertDontSee('31.37')->assertDontSee('min="', false);

        // The buyer's own thread page does not carry it either.
        $offer = $this->open($buyer, $lot, '100', '35');
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertOk()->assertDontSee('31.37');
        $this->assertStringNotContainsString('31.37', json_encode($offer->fresh()->toArray()));
        $this->assertStringNotContainsString('31.37', json_encode(PriceOfferEvent::all()->toArray()));
        // The seller sees their own minimum as a counter hint.
        $this->actingAs($lot->farmer)->get(route('negotiations.show', $offer))->assertSee('31.37');
    }

    public function test_t08_who_may_offer(): void
    {
        $farmer = $this->farmer();
        $lot = $this->cropLot($farmer);

        // Guests are sent to sign in; the owner cannot bargain with themselves.
        $this->post(route('marketplace.offers.store', $lot), ['quantity' => '100', 'unit_price' => '35', 'submission_token' => (string) Str::uuid()])
            ->assertRedirect(route('login'));
        $this->sendOffer($farmer, $lot, '100', '35')->assertForbidden();

        // A farmer who also buys can negotiate on ANOTHER farmer's crop, and an account with no buyer role can too
        // (IA §2: anyone signed in can buy).
        $multi = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $this->sendOffer($multi, $lot, '100', '35')->assertSessionHasNoErrors();
        $this->sendOffer(User::factory()->create(), $lot, '100', '35')->assertSessionHasNoErrors();

        // A fixed-price lot (no bulk settings) refuses offers; a hidden one is not found.
        $fixed = CropListing::factory()->create();
        $this->sendOffer($this->buyer(), $fixed, '100', '30')->assertForbidden();
        $hidden = $this->cropLot(null, ['status' => 'unpublished']);
        $this->sendOffer($this->buyer(), $hidden, '100', '35')->assertNotFound();

        $this->assertSame(2, PriceOffer::count());
    }

    public function test_t08_a_farmer_buys_a_farm_supply_from_its_seller(): void
    {
        $seller = $this->seller();
        $product = $this->supply($seller);
        $farmer = $this->farmer();

        $this->actingAs($farmer)->get(route('shop.show', $product))->assertOk()->assertSee('Send bulk offer')->assertDontSee('400.00');
        $offer = $this->open($farmer, $product, '20', '420');

        $this->assertSame([$farmer->id, $seller->id, null, $product->id, 'Organic compost', 'bag', '20.000', '450.00'],
            [$offer->buyer_id, $offer->seller_id, $offer->crop_listing_id, $offer->agricultural_product_id, $offer->item_name, $offer->unit_code, $offer->quantity, $offer->listed_unit_price]);
        $this->actingAs($farmer)->get(route('negotiations.show', $offer))->assertOk()->assertSee('Waiting for the seller to answer')->assertSee('8,400');
        $this->sendOffer($seller, $product, '20', '420')->assertForbidden();
    }

    public function test_t09_retries_and_one_open_thread_per_buyer_and_item(): void
    {
        $lot = $this->cropLot();
        $buyer = $this->buyer();
        $token = (string) Str::uuid();

        $first = $this->sendOffer($buyer, $lot, '100', '35', $token);
        $offer = PriceOffer::firstOrFail();
        $first->assertRedirect(route('negotiations.show', $offer))->assertSessionHas('status', 'Your offer was sent. Now the farmer can accept it, decline it or reply with another price.');

        // Same form again (double tap / retry): the original thread, nothing new.
        $this->sendOffer($buyer, $lot, '100', '35.00', $token)->assertRedirect(route('negotiations.show', $offer))
            ->assertSessionHas('status', 'This offer was already sent from your earlier submission. Nothing was sent twice.');
        // Same token, different terms: a conflict, nothing saved.
        $this->sendOffer($buyer, $lot, '120', '35', $token)->assertStatus(409)->assertSee('was already used');
        // A new form while the first negotiation is open: sent back to it; the new price is NOT sent.
        $this->sendOffer($buyer, $lot, '200', '38')->assertRedirect(route('negotiations.show', $offer))
            ->assertSessionHas('status', 'You already have an open negotiation for this item, shown below. Your new price was not sent.');

        $this->assertSame(1, PriceOffer::count());
        $this->assertSame([PriceOfferEvent::KIND_OFFER], $this->kinds($offer));
        $this->assertSame(['100.000', '35.00', 1], [$offer->fresh()->quantity, $offer->fresh()->current_unit_price, $offer->fresh()->version]);

        // The public page links to the open negotiation instead of a second form.
        $this->actingAs($buyer)->get(route('marketplace.show', $lot))->assertSee('You are already negotiating this item')->assertDontSee('Send bulk offer');
        // A second buyer negotiates independently.
        $this->open($this->buyer(), $lot, '100', '36');
        $this->assertSame(2, PriceOffer::count());
    }

    public function test_the_database_allows_only_one_open_thread_per_buyer_and_item(): void
    {
        $lot = $this->cropLot();
        $offer = $this->open($this->buyer(), $lot);

        $this->expectException(UniqueConstraintViolationException::class);
        PriceOffer::query()->toBase()->insert(array_merge(
            Arr::except($offer->getAttributes(), ['id']),
            ['submission_token' => (string) Str::uuid()],
        ));
    }

    public function test_failed_offers_are_rate_limited_too(): void
    {
        $lot = $this->cropLot();
        $buyer = $this->buyer();

        for ($i = 0; $i < 10; $i++) {
            $this->sendOffer($buyer, $lot, '100', '10')->assertSessionHasErrors('unit_price'); // below the minimum
        }
        // The 11th try within a minute is refused before any price is compared: guessing the minimum is slow.
        $this->sendOffer($buyer, $lot, '100', '33')->assertStatus(429);
        $this->assertSame(0, PriceOffer::count());
    }
}
