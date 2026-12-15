<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\SpecialProduct;
use App\Services\CropListingPhotoService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Issue #71: recording a special product, its rules and its optional photo. */
class RecordSpecialProductTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);
    }

    public function test_mawa_ghat_is_a_market_with_its_location(): void
    {
        $mawa = $this->mawaGhat();

        $this->assertSame('মাওয়া ঘাট', $mawa->name_bn);
        $this->assertSame(['Louhajang', 'Munshiganj'], [$mawa->upazila, $mawa->district]);
        $this->assertTrue($mawa->hasLocation());
        $this->assertSame(['23.477900', '90.253710'], [(string) $mawa->latitude, (string) $mawa->longitude]);
        $this->assertArrayHasKey($mawa->id, Market::options());
    }

    public function test_a_contributor_records_a_special_product_and_sees_its_page(): void
    {
        $contributor = $this->contributor();

        $this->actingAs($contributor)->get(route('contributor.special-products.create'))->assertOk()
            ->assertSee('Record a special product')->assertSee('Mawa Ghat');

        $response = $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm());

        $special = SpecialProduct::sole();
        $response->assertRedirect(route('special-products.show', $special));
        $this->assertSame($contributor->id, $special->contributor_id);
        $this->assertSame($this->mawaGhat()->id, $special->market_id);
        $this->assertSame('250000.00', $special->unit_price);
        $this->assertSame(['piece', 'fish_hilsa', 1], [$special->unit, $special->item_code, $special->version]);
        $this->assertSame(MarketPrice::today(), $special->seen_on->toDateString());
        $this->assertFalse($special->hasPhoto());

        $this->followRedirects($response)->assertSee('Special product recorded.')->assertSee('মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!');
    }

    public function test_bangla_digits_are_accepted_and_the_optional_fields_may_be_empty(): void
    {
        $this->actingAs($this->contributor())->post(route('contributor.special-products.store'), $this->validForm([
            'unit_price' => '৫০০০.৫০', 'unit' => 'kg', 'item_code' => '', 'story' => '', 'product_name' => 'Camel meat',
        ]))->assertSessionHasNoErrors();

        $special = SpecialProduct::sole();
        $this->assertSame('5000.50', $special->unit_price);
        $this->assertNull($special->item_code);
        $this->assertNull($special->story);
    }

    public function test_the_server_sets_who_recorded_it_and_its_version_whatever_the_form_sends(): void
    {
        $contributor = $this->contributor();
        $other = $this->contributor();

        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm([
            'contributor_id' => $other->id, 'version' => 99, 'photo_path' => 'secrets/../../.env',
        ]))->assertSessionHasNoErrors();

        $special = SpecialProduct::sole();
        $this->assertSame([$contributor->id, 1, null], [$special->contributor_id, $special->version, $special->photo_path]);
    }

    public function test_the_same_form_sent_twice_records_one_special_product(): void
    {
        $contributor = $this->contributor();
        $form = $this->validForm();

        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $form);
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $form)
            ->assertSessionHas('status', 'This special product was already recorded from your earlier submission. Nothing was added twice.');

        $this->assertSame(1, SpecialProduct::count());
    }

    public function test_it_must_be_seen_today_or_yesterday_in_bangladesh(): void
    {
        $contributor = $this->contributor();
        $today = Carbon::parse(MarketPrice::today());

        foreach ([$today->copy()->subDays(2), $today->copy()->addDay()] as $day) {
            $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['seen_on' => $day->toDateString()]))
                ->assertSessionHasErrors('seen_on');
        }
        $this->assertSame(0, SpecialProduct::count());

        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['seen_on' => SpecialProduct::yesterday()]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SpecialProduct::count());
    }

    public function test_the_price_is_a_plain_positive_number_up_to_ten_crore(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $contributor = $this->contributor();

        foreach (['0', '0.00', '-5', '5,000', '৳5000', '5000.555', '1e5', '100000000.01', '1000000000'] as $price) {
            $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['unit_price' => $price]))
                ->assertSessionHasErrors('unit_price');
        }
        $this->assertSame(0, SpecialProduct::count());

        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['unit_price' => '100000000']))
            ->assertSessionHasNoErrors();
        $this->assertSame('100000000.00', SpecialProduct::sole()->unit_price);
    }

    public function test_the_headline_product_unit_and_price_list_product_are_checked(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // more than 10 refused forms in a minute here
        $contributor = $this->contributor();

        foreach ([
            'title' => ['', 'Hi', str_repeat('a', 81)],
            'product_name' => ['', str_repeat('a', 61)],
            'unit' => ['', 'maund', 'gram'],
            'item_code' => ['camel', 'fish_shark'],
            'market_id' => ['', '999999'],
            'story' => [str_repeat('a', 301)],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm([$field => $value]))
                    ->assertSessionHasErrors($field);
            }
        }

        $this->assertSame(0, SpecialProduct::count());
    }

    public function test_a_contributor_can_record_at_most_ten_a_day_but_a_resent_form_is_not_refused(): void
    {
        $contributor = $this->contributor();
        $first = $this->validForm();
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $first);
        SpecialProduct::factory()->count(SpecialProduct::DAILY_LIMIT - 1)->for($contributor, 'contributor')->create();

        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm())
            ->assertSessionHasErrors('title');
        $this->assertSame(SpecialProduct::DAILY_LIMIT, SpecialProduct::count());

        // The first form again (a retry on a bad connection) is answered, not refused.
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $first)->assertSessionHasNoErrors();

        // Another contributor has their own limit.
        $this->actingAs($this->contributor())->post(route('contributor.special-products.store'), $this->validForm())->assertSessionHasNoErrors();

        // Yesterday's count does not matter today.
        $this->travel(1)->days();
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['seen_on' => MarketPrice::today()]))
            ->assertSessionHasNoErrors();
    }

    public function test_more_than_ten_forms_a_minute_are_slowed_down(): void
    {
        $contributor = $this->contributor();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['unit_price' => '0']))
                ->assertSessionHasErrors('unit_price');
        }
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm())->assertStatus(429);

        $this->assertSame(0, SpecialProduct::count());
    }

    public function test_a_photo_is_re_encoded_privately_and_served_by_its_route(): void
    {
        $this->actingAs($this->contributor())->post(route('contributor.special-products.store'), $this->validForm([
            'photo' => UploadedFile::fake()->image('ilish.png', 1200, 675),
        ]))->assertSessionHasNoErrors();

        $special = SpecialProduct::sole();
        $this->assertStringStartsWith(SpecialProduct::PHOTO_DIRECTORY.'/', $special->photo_path);
        $this->assertStringEndsWith('.jpg', $special->photo_path);
        $this->assertSame([1200, 675], [$special->photo_width, $special->photo_height]);
        $this->assertCount(2, Storage::disk(CropListingPhotoService::DISK)->files(SpecialProduct::PHOTO_DIRECTORY));

        auth()->logout();
        $this->get($special->photoUrl('display'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($special->photoUrl('thumb'))->assertOk();
        $this->get(route('special-products.show', $special))->assertSee($special->photoUrl('display'), false);
        $this->get('/special-products/'.$special->id.'/photo/original')->assertNotFound();
    }

    public function test_unsafe_or_unsupported_photos_are_refused_and_nothing_is_saved(): void
    {
        $contributor = $this->contributor();

        foreach ([
            UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
            UploadedFile::fake()->create('fake.jpg', 10, 'image/jpeg'),
            UploadedFile::fake()->image('big.jpg', 100, 100)->size(6000),
            UploadedFile::fake()->create('photo.gif', 10, 'image/gif'),
        ] as $file) {
            $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm(['photo' => $file]))
                ->assertSessionHasErrors('photo');
        }

        $this->assertSame(0, SpecialProduct::count());
        $this->assertSame([], Storage::disk(CropListingPhotoService::DISK)->allFiles());
    }

    public function test_the_database_refuses_a_bad_price_unit_or_half_a_photo(): void
    {
        $special = SpecialProduct::factory()->create();

        foreach ([
            ['unit_price' => '0'],
            ['unit_price' => '100000000.01'],
            ['unit' => 'maund'],
            ['photo_path' => 'special-product-photos/a.jpg'],
            ['deleted_at' => now()],
        ] as $change) {
            try {
                DB::table('special_products')->where('id', $special->id)->update($change);
                $this->fail('The database accepted '.json_encode($change));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
