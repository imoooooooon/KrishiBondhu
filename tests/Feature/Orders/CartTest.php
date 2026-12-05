<?php

namespace Tests\Feature\Orders;

use App\Models\CartItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F5 spec §9, §13 "Cart writes", §17 T01, T02, T16: the persistent cart holds no stock and only its owner can change it. */
class CartTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    public function test_t01_add_update_remove_and_a_double_tap_adds_once(): void
    {
        $crop = $this->crop();
        $tania = $this->buyer();
        $token = (string) Str::uuid();

        $this->addToCart($tania, $crop, '1', $token)->assertRedirect($crop->publicUrl())->assertSessionHas('cart_status');
        $this->addToCart($tania, $crop, '1', $token); // the same form again
        $this->assertSame('1.000', (string) $this->line($tania, $crop)->quantity);
        $this->addToCart($tania, $crop, '1.5'); // a new, intended add: increases the line
        $this->assertSame('2.500', (string) $this->line($tania, $crop)->quantity);
        $this->assertSame('12.500', $this->stock($crop), 'the cart holds no stock');

        $cart = $this->line($tania, $crop)->cart;
        $this->actingAs($tania)->get(route('cart.show'))->assertOk()->assertSee('Potato — Diamant')->assertSee('100.00')->assertSee('Review this order');

        $this->actingAs($tania)->patch(route('cart.items.update', $this->line($tania, $crop)), ['quantity' => '৩', 'cart_version' => $cart->fresh()->version])
            ->assertRedirect(route('cart.show'));
        $this->assertSame('3.000', (string) $this->line($tania, $crop)->quantity, 'absolute quantity, Bangla digits accepted');

        // A form from a tab opened before that change is refused instead of overwriting.
        $this->actingAs($tania)->from(route('cart.show'))->patch(route('cart.items.update', $this->line($tania, $crop)), ['quantity' => '9', 'cart_version' => $cart->version])
            ->assertSessionHasErrors('cart');
        $this->assertSame('3.000', (string) $this->line($tania, $crop)->quantity);

        $this->actingAs($tania)->delete(route('cart.items.destroy', $this->line($tania, $crop)), ['cart_version' => $cart->fresh()->version]);
        $this->assertNull($this->line($tania, $crop));
        $this->assertSame('12.500', $this->stock($crop));
    }

    /** @return array<string, array{string, bool}> bag quantities (60 in stock) => accepted? */
    public static function bagQuantities(): array
    {
        return [
            'a whole number' => ['10', true],
            'all of the stock' => ['60', true],
            'a fractional bag' => ['2.5', false],
            'zero' => ['0', false],
            'negative' => ['-1', false],
            'too many decimals' => ['1.0001', false],
            'more than the stock' => ['61', false],
        ];
    }

    #[DataProvider('bagQuantities')]
    public function test_t02_a_farmer_buys_a_supply_with_its_unit_rules(string $quantity, bool $accepted): void
    {
        $supply = $this->supply();
        $farmer = $this->farmer(); // R25: farmers buy farm supplies

        $response = $this->addToCart($farmer, $supply, $quantity);

        $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('cart_quantity');
        $this->assertSame($accepted ? 1 : 0, CartItem::count());
    }

    public function test_t16_owners_strangers_and_hidden_items(): void
    {
        $farmer = $this->farmer();
        $crop = $this->crop($farmer);
        $tania = $this->buyer();

        $this->addToCart($farmer, $crop, '1')->assertForbidden(); // your own item
        $this->addToCart(User::factory()->withRoles(Role::FARMER, Role::BUYER)->create(), $crop, '1')->assertSessionHasNoErrors(); // multi-role buyer

        $this->addToCart($tania, $crop, '1');
        $line = $this->line($tania, $crop);
        $stranger = $this->buyer();
        $this->actingAs($stranger)->patch(route('cart.items.update', $line), ['quantity' => '2', 'cart_version' => 1])->assertNotFound();
        $this->actingAs($stranger)->delete(route('cart.items.destroy', $line), ['cart_version' => 1])->assertNotFound();
        $this->assertNotNull($line->fresh());

        $hidden = $this->crop(null, ['status' => 'unpublished']);
        $this->addToCart($tania, $hidden, '1')->assertNotFound();
        $soldOut = $this->crop(null, ['quantity' => '0']);
        $this->addToCart($tania, $soldOut, '1')->assertSessionHasErrors(['cart_quantity' => 'This item is sold out.']);
        $this->actingAs($tania)->get($soldOut->publicUrl())->assertSee('Sold out')->assertDontSee('Add to cart');

        $this->app['auth']->forgetGuards();
        $this->get(route('cart.show'))->assertRedirect(route('login'));
    }
}
