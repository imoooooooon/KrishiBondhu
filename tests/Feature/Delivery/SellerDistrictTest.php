<?php

namespace Tests\Feature\Delivery;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\Role;
use App\Models\User;
use App\Services\Districts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F4: farmers and sellers must choose their district, because the delivery rate depends on it. */
class SellerDistrictTest extends TestCase
{
    use RefreshDatabase;

    /** role, form page, store route */
    public static function sellers(): array
    {
        return [
            'farmer' => [Role::FARMER, 'farmer.listings.create', 'farmer.listings.store'],
            'farm-supply seller' => [Role::SELLER, 'seller.products.create', 'seller.products.store'],
        ];
    }

    #[DataProvider('sellers')]
    public function test_a_new_item_needs_a_district_from_the_list(string $role, string $form, string $store): void
    {
        $seller = User::factory()->withRoles($role)->create();

        $this->actingAs($seller)->get(route($form))->assertOk()->assertSee('name="district"', false)->assertSee('Cumilla');
        foreach (['', 'Dadar Gorur', 'bogura'] as $district) {
            $this->post(route($store), ['district' => $district])->assertSessionHasErrors('district');
        }
        $this->post(route($store), ['district' => 'Bogura'])->assertSessionDoesntHaveErrors('district');
    }

    public function test_an_old_item_without_a_district_cannot_be_saved_until_one_is_chosen(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $listing = CropListing::factory()->for($farmer, 'farmer')->create(['district' => null]);
        $seller = User::factory()->withRoles(Role::SELLER)->create();
        $product = AgriculturalProduct::factory()->for($seller, 'seller')->create(['district' => null]);

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), ['operation' => 'save', 'version' => 1])
            ->assertSessionHasErrors('district');
        $this->actingAs($seller)->patch(route('seller.products.update', $product), ['operation' => 'save', 'version' => 1])
            ->assertSessionHasErrors('district');
    }

    /** How the migration fills older rows from the typed area. */
    public function test_the_district_is_read_from_a_typed_area(): void
    {
        $areas = [
            'Shibganj, Bogura' => 'Bogura',
            'Sherpur, Bogura' => 'Bogura', // Sherpur is a district too: the last one named wins
            'শেরপুর, বগুড়া' => 'Bogura',
            'savar, DHAKA' => 'Dhaka',
            'Kotwali, Comilla' => 'Cumilla', // the older spelling
            'Chapai Nawabganj Sadar' => 'Chapainawabganj',
            'Dadar Gorur' => null,
            '' => null,
        ];

        foreach ($areas as $area => $district) {
            $this->assertSame($district, Districts::inText($area), $area);
        }
        $this->assertNull(Districts::inText(null));
    }
}
