<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use App\Services\CropListingPhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Issue #71: the breaking market news slider on the landing page, and the strip on the crop marketplace. Real data only. */
class HomeNewsSliderTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    public function test_without_breaking_news_the_landing_page_is_unchanged(): void
    {
        SpecialProduct::factory()->seenDaysAgo(3)->create(['title' => 'Old news camel']);

        $this->get(route('home'))->assertOk()
            ->assertDontSee('Today in the markets')->assertDontSee('Old news camel')->assertDontSee('data-news-slider', false)
            ->assertSee('Sell your harvest at a fair price.');
    }

    public function test_breaking_special_products_are_slides_newest_first_linking_to_their_pages(): void
    {
        $mawa = $this->mawaGhat();
        $older = SpecialProduct::factory()->for($mawa)->seenDaysAgo(2)->create(['title' => 'Camel meat at ৳5000 a kg']);
        $newest = SpecialProduct::factory()->for($mawa)->create(['title' => 'মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!', 'unit_price' => '250000.00', 'unit' => 'piece']);
        $withdrawn = SpecialProduct::factory()->create(['title' => 'Withdrawn pumpkin']);
        $withdrawn->forceFill(['withdrawal_reason' => 'Recorded twice.', 'deleted_at' => now()])->save();

        $this->get(route('home'))->assertOk()
            ->assertSee('Today in the markets')
            ->assertSeeInOrder(['মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!', 'Camel meat at ৳5000 a kg', 'Sell your harvest at a fair price.'])
            ->assertSee(route('special-products.show', $newest), false)
            ->assertSee(route('special-products.show', $older), false)
            ->assertSee('Mawa Ghat')->assertSee('2,50,000')->assertSee('1 of 2')
            ->assertSee('data-news-prev', false)->assertSee('js/home-news.js', false)
            ->assertDontSee('Withdrawn pumpkin');
    }

    public function test_one_news_item_needs_no_controls_and_a_slide_without_a_photo_gets_a_placeholder(): void
    {
        SpecialProduct::factory()->create(['title' => 'Only one today']);

        $this->get(route('home'))->assertOk()
            ->assertSee('Only one today')->assertSee('news-slide__placeholder', false)
            ->assertDontSee('data-news-prev', false)->assertDontSee('data-news-dot', false);
    }

    public function test_a_slide_shows_the_contributors_photo(): void
    {
        Storage::fake(CropListingPhotoService::DISK);
        $this->actingAs($this->contributor())->post(route('contributor.special-products.store'), $this->validForm([
            'photo' => UploadedFile::fake()->image('ilish.jpg', 1200, 675),
        ]))->assertSessionHasNoErrors();
        auth()->logout();

        $special = SpecialProduct::sole();
        $this->get(route('home'))->assertOk()->assertSee($special->photoUrl('display'), false);
        $this->get($special->photoUrl('display'))->assertOk();
    }

    public function test_at_most_eight_slides_are_shown(): void
    {
        SpecialProduct::factory()->count(SpecialProduct::SLIDER_LIMIT + 2)->create();

        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(SpecialProduct::SLIDER_LIMIT, substr_count($html, 'data-news-slide>'));
    }

    public function test_the_slider_is_in_bangla_for_bangla_visitors(): void
    {
        SpecialProduct::factory()->for($this->mawaGhat())->count(2)->create();

        $this->withSession(['locale' => 'bn'])->get(route('home'))->assertOk()
            ->assertSee('আজ বাজারে')->assertSee('মাওয়া ঘাট')->assertSee('খবরটি পড়ুন')->assertSee('থামান')->assertSee('২-এর মধ্যে ১');
    }

    public function test_the_crop_marketplace_shows_breaking_special_products_to_everyone(): void
    {
        SpecialProduct::factory()->create(['title' => 'Giant hilsa today']);
        SpecialProduct::factory()->seenDaysAgo(3)->create(['title' => 'Old news camel']);

        foreach ([null, User::factory()->withRoles(Role::BUYER)->create(), User::factory()->withRoles(Role::FARMER)->create()] as $user) {
            ($user ? $this->actingAs($user) : $this)->get(route('marketplace.index'))->assertOk()
                ->assertSee('Special products right now')->assertSee('Giant hilsa today')->assertDontSee('Old news camel');
        }

        // A wrong filter still shows its error page, without the strip.
        $this->get(route('marketplace.index', ['min_price' => 'abc']))->assertOk()->assertDontSee('Special products right now');
    }
}
