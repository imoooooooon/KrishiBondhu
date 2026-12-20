<?php

namespace Tests\Feature\Account;

use App\Models\AgriculturalProduct;
use App\Models\AnimalHealthRecord;
use App\Models\Cattle;
use App\Models\CropHealthRecord;
use App\Models\CropListing;
use App\Models\Role;
use App\Models\SoilGuidanceRecord;
use App\Models\SpecialProduct;
use App\Models\User;
use App\Services\CropListingPhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F24: the low-data switch on the preferences page, and which photos each page then downloads. */
class LowDataModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);
    }

    private function farmer(bool $lowData): User
    {
        return User::factory()->withRoles(Role::FARMER)->create(['low_data_mode' => $lowData]);
    }

    public function test_guests_cannot_open_or_change_preferences(): void
    {
        $this->get(route('preferences.edit'))->assertRedirect(route('login'));
        $this->patch(route('preferences.update'), ['low_data_mode' => '1'])->assertRedirect(route('login'));
        $this->get(route('home'))->assertOk()->assertDontSee('data-low-data', false);
    }

    public function test_it_is_off_for_a_new_account_until_the_user_turns_it_on_and_off_again(): void
    {
        $user = User::factory()->withRoles(Role::FARMER)->create();
        $other = User::factory()->create();
        $this->assertFalse($user->fresh()->low_data_mode);

        $this->actingAs($user)->get(route('preferences.edit'))->assertOk()
            ->assertSee('Low-data mode')->assertDontSee('data-low-data', false)
            ->assertSee('aria-current="page"', false);

        $this->patch(route('preferences.update'), ['low_data_mode' => '1'])->assertRedirect(route('preferences.edit'));
        $this->assertTrue($user->fresh()->low_data_mode);
        $this->assertFalse($other->fresh()->low_data_mode);
        $this->get(route('preferences.edit'))->assertSee('Low-data mode is on.')->assertSee('data-low-data', false);

        $this->patch(route('preferences.update'), ['low_data_mode' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->low_data_mode);
        $this->get(route('dashboard'))->assertDontSee('data-low-data', false);
    }

    public function test_a_missing_or_wrong_value_changes_nothing(): void
    {
        $user = $this->farmer(lowData: true);

        foreach ([[], ['low_data_mode' => ''], ['low_data_mode' => 'maybe'], ['low_data_mode' => '2']] as $form) {
            $this->actingAs($user)->patch(route('preferences.update'), $form)->assertSessionHasErrors('low_data_mode');
        }

        $this->assertTrue($user->fresh()->low_data_mode);
    }

    public function test_the_cattle_page_loads_the_small_photo_and_links_to_the_full_one(): void
    {
        $farmer = $this->farmer(lowData: true);
        $cattle = Cattle::factory()->for($farmer, 'farmer')->create();

        $this->actingAs($farmer)->get(route('cattle.show', $cattle))->assertOk()
            ->assertSee('<img src="'.$cattle->photoUrl('thumb').'"', false)
            ->assertDontSee('<img src="'.$cattle->photoUrl('display').'"', false)
            ->assertSee('href="'.$cattle->photoUrl('display').'"', false)
            ->assertSee('Show the full photo');
    }

    public function test_with_the_mode_off_pages_show_the_full_photo_and_no_extra_link(): void
    {
        $farmer = $this->farmer(lowData: false);
        $cattle = Cattle::factory()->for($farmer, 'farmer')->create();

        $this->actingAs($farmer)->get(route('cattle.show', $cattle))->assertOk()
            ->assertSee('<img src="'.$cattle->photoUrl('display').'"', false)
            ->assertDontSee('Show the full photo');
    }

    public function test_the_crop_gallery_swaps_small_photos_and_keeps_the_links_to_the_full_ones(): void
    {
        $listing = CropListing::factory()->withPhotos(2)->create();
        $url = route('marketplace.show', $listing);
        [$first, $second] = $listing->photos()->orderBy('position')->get()->all();

        $this->get($url)->assertOk()
            ->assertSee('data-src="'.$second->url('display').'"', false)->assertDontSee('Show the full photo');

        $this->actingAs($this->farmer(lowData: true))->get($url)->assertOk()
            ->assertSee('<img src="'.$first->url('thumb').'"', false)
            ->assertDontSee('src="'.$first->url('display').'"', false)
            ->assertDontSee('src="'.$second->url('display').'"', false)
            ->assertSee('href="'.$first->url('display').'"', false)
            ->assertSee('data-full="'.$second->url('display').'"', false);
    }

    public function test_farm_supplies_special_products_and_home_news_use_the_small_photo(): void
    {
        $product = AgriculturalProduct::factory()->withPhoto()->create();
        $special = SpecialProduct::factory()->create([
            'photo_path' => 'special/a-display.jpg', 'photo_thumbnail_path' => 'special/a-thumb.jpg',
            'photo_width' => 1600, 'photo_height' => 900,
        ]);
        $this->actingAs($this->farmer(lowData: true));

        foreach ([[route('shop.show', $product), $product], [route('special-products.show', $special), $special], [route('home'), $special]] as [$url, $item]) {
            $this->get($url)->assertOk()
                ->assertSee('src="'.$item->photoUrl('thumb').'"', false)
                ->assertDontSee('src="'.$item->photoUrl('display').'"', false);
        }
    }

    public function test_guidance_pages_download_no_photo_until_the_farmer_asks_for_it(): void
    {
        $farmer = $this->farmer(lowData: true);
        $records = [
            'guidance.soil.show' => SoilGuidanceRecord::factory()->for($farmer, 'farmer')->withPhoto()->completed()->create(),
            'guidance.crop-health.show' => CropHealthRecord::factory()->for($farmer, 'farmer')->withPhoto()->completed()->create(),
            'guidance.animal-health.show' => AnimalHealthRecord::factory()->for($farmer, 'farmer')->withPhoto()->completed()->create(),
        ];

        foreach ($records as $route => $record) {
            $this->actingAs($farmer)->get(route($route, $record))->assertOk()
                ->assertDontSee('src="'.$record->photoUrl().'"', false)
                ->assertSee('href="'.$record->photoUrl().'"', false)
                ->assertSee('Show the photo');
        }

        $farmer->update(['low_data_mode' => false]);
        foreach ($records as $route => $record) {
            $this->get(route($route, $record))->assertSee('src="'.$record->photoUrl().'"', false)->assertDontSee('Show the photo');
        }
    }

    public function test_the_page_is_in_bangla_for_a_bangla_user(): void
    {
        $user = User::factory()->create(['locale' => 'bn']);

        $this->actingAs($user)->get(route('preferences.edit'))->assertOk()
            ->assertSee('কম ডেটা মোড')->assertDontSee('Low-data mode');
    }
}
