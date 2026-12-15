<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Issue #71: who may record, correct and withdraw special products. Every request is sent directly, as an attacker
 * would, instead of relying on buttons being hidden.
 */
class SpecialProductAccessTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    public function test_guests_are_sent_to_log_in_from_the_contributor_pages(): void
    {
        $special = SpecialProduct::factory()->create();

        foreach ([
            $this->get(route('contributor.special-products.index')),
            $this->get(route('contributor.special-products.create')),
            $this->post(route('contributor.special-products.store'), $this->validForm()),
            $this->get(route('contributor.special-products.edit', $special)),
            $this->patch(route('contributor.special-products.update', $special), $this->editForm($special, ['title' => 'Changed by a guest'])),
            $this->delete(route('contributor.special-products.destroy', $special), ['confirm_withdraw' => '1', 'version' => 1, 'withdrawal_reason' => 'Guest says so']),
        ] as $response) {
            $response->assertRedirect(route('login'));
        }

        $this->assertSame(1, SpecialProduct::count());
        $this->assertSame(1, $special->fresh()->version);
    }

    public function test_users_without_the_contributor_role_are_forbidden_even_administrators(): void
    {
        foreach ([Role::BUYER, Role::FARMER, Role::SELLER, Role::ADMIN] as $role) {
            $user = User::factory()->withRoles($role)->create();

            $this->actingAs($user)->get(route('contributor.special-products.index'))->assertForbidden();
            $this->actingAs($user)->get(route('contributor.special-products.create'))->assertForbidden();
            $this->actingAs($user)->post(route('contributor.special-products.store'), $this->validForm())->assertForbidden();
        }

        $this->assertSame(0, SpecialProduct::count());
    }

    public function test_another_contributors_special_product_is_not_found(): void
    {
        $special = SpecialProduct::factory()->create();
        $intruder = $this->contributor();

        $this->actingAs($intruder)->get(route('contributor.special-products.edit', $special))->assertNotFound();
        $this->actingAs($intruder)->patch(route('contributor.special-products.update', $special), $this->editForm($special, ['title' => 'Hijacked headline']))
            ->assertNotFound();
        $this->actingAs($intruder)->delete(route('contributor.special-products.destroy', $special), [
            'confirm_withdraw' => '1', 'version' => 1, 'withdrawal_reason' => 'Not mine but still',
        ])->assertNotFound();

        $this->assertSame([1, 'Huge hilsa at the ghat today'], [$special->fresh()->version, $special->fresh()->title]);
        $this->assertNotSoftDeleted($special);
    }

    public function test_after_seven_days_it_can_no_longer_be_changed(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create();

        $this->travel(SpecialProduct::CORRECTION_DAYS)->days();
        $this->travel(1)->minutes();

        $this->actingAs($contributor)->get(route('contributor.special-products.edit', $special))
            ->assertForbidden()->assertSee('can no longer be changed');
        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, ['title' => 'Too late to change']))
            ->assertForbidden();
        $this->actingAs($contributor)->get(route('contributor.special-products.index'))->assertOk()->assertSee('Locked (history)');
    }

    public function test_my_special_products_shows_only_the_contributors_own(): void
    {
        $contributor = $this->contributor();
        SpecialProduct::factory()->for($contributor, 'contributor')->create(['title' => 'My giant pumpkin']);
        SpecialProduct::factory()->create(['title' => 'Someone else’s camel']);

        $this->actingAs($contributor)->get(route('contributor.special-products.index'))
            ->assertOk()->assertSee('My giant pumpkin')->assertDontSee('Someone else’s camel')->assertSee('Breaking');
    }

    public function test_the_empty_list_invites_the_contributor_and_my_prices_links_here(): void
    {
        $contributor = $this->contributor();

        $this->actingAs($contributor)->get(route('contributor.special-products.index'))
            ->assertOk()->assertSee('You have not recorded any special products');
        $this->actingAs($contributor)->get(route('contributor.prices.index'))
            ->assertSee(route('contributor.special-products.index'), false);
    }
}
