<?php

namespace Tests\Feature\BulkRequests;

use App\Models\CropListing;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** F2 spec §17 T01–T06: the public marketplace search and the farmer-declared sorting grade. */
class MarketplaceSearchTest extends TestCase
{
    use BulkRequestHelpers, RefreshDatabase;

    /** @return list<int> ids of the listings on the page, in page order */
    private function resultIds(array $query = []): array
    {
        return $this->get(route('marketplace.index', $query))->assertOk()->viewData('listings')->pluck('id')->all();
    }

    public function test_t01_without_filters_the_list_is_the_f1_list(): void
    {
        $farmer = $this->farmer();
        $older = CropListing::factory()->for($farmer, 'farmer')->create(['published_at' => now()->subDays(2)]);
        $newer = CropListing::factory()->for($farmer, 'farmer')->create(['published_at' => now()->subDay()]);
        CropListing::factory()->for($farmer, 'farmer')->unpublished()->create();
        CropListing::factory()->for($farmer, 'farmer')->create()->delete();

        $this->assertSame([$newer->id, $older->id], $this->resultIds());

        // Signing in as the owner never shows their own hidden or removed lots on the public page.
        $this->actingAs($farmer)->get(route('marketplace.index'))->assertOk();
        $this->assertSame([$newer->id, $older->id], $this->actingAs($farmer)->get(route('marketplace.index'))->viewData('listings')->pluck('id')->all());
    }

    public function test_t02_all_filters_combine_and_survive_pagination(): void
    {
        $farmer = $this->farmer();
        $match = fn (array $extra = []) => CropListing::factory()->for($farmer, 'farmer')->create(array_merge([
            'crop_name' => 'Potato — Diamant', 'public_area' => 'Sherpur, Bogura', 'quality_grade' => 'sorted',
            'unit_code' => 'kg', 'price_per_unit' => '40.00',
        ], $extra));

        $matches = collect(range(1, 13))->map(fn () => $match());
        $match(['crop_name' => 'Onion']);                     // wrong crop
        $match(['public_area' => 'Savar, Dhaka']);            // wrong area
        $match(['quality_grade' => 'mixed']);                 // wrong sorting
        $match(['unit_code' => 'tonne']);                     // wrong unit
        $match(['price_per_unit' => '46.00']);                // too expensive
        $match(['price_per_unit' => '29.99']);                // too cheap

        $filters = ['q' => 'potato', 'area' => 'bogura', 'quality' => 'sorted', 'unit' => 'kg', 'min_price' => '30', 'max_price' => '45'];
        $response = $this->get(route('marketplace.index', $filters))->assertOk()->assertSee('13 crops match your search');

        $page1 = $response->viewData('listings');
        $this->assertCount(12, $page1);
        $this->assertStringContainsString('max_price=45', $page1->nextPageUrl());
        $page2 = $this->resultIds($filters + ['page' => 2]);

        $this->assertEqualsCanonicalizing($matches->pluck('id')->all(), [...$page1->pluck('id')->all(), ...$page2]);
        $this->assertSame(19, $this->get(route('marketplace.index'))->viewData('listings')->total(), 'clearing the filters restores the full list');
    }

    public function test_t03_text_is_matched_literally_including_bangla_and_wildcards(): void
    {
        $farmer = $this->farmer();
        $bangla = CropListing::factory()->for($farmer, 'farmer')->create(['crop_name' => 'আলু (ডায়মন্ড)', 'public_area' => 'শেরপুর, বগুড়া']);
        $percent = CropListing::factory()->for($farmer, 'farmer')->create(['crop_name' => 'Rice 100% clean', 'public_area' => 'A_B area']);
        CropListing::factory()->for($farmer, 'farmer')->create(['crop_name' => 'Rice 1000 clean', 'public_area' => 'AXB area']);
        $slash = CropListing::factory()->for($farmer, 'farmer')->create(['crop_name' => 'Mango\\Fazli']);

        $this->assertSame([$bangla->id], $this->resultIds(['q' => 'আলু']));
        $this->assertSame([$bangla->id], $this->resultIds(['area' => 'বগুড়া']));
        $this->assertSame([$percent->id], $this->resultIds(['q' => '100%']), '% is not a wildcard');
        $this->assertSame([$percent->id], $this->resultIds(['area' => 'A_B']), '_ is not a wildcard');
        $this->assertSame([$slash->id], $this->resultIds(['q' => 'Mango\\F']));
        $this->assertSame([], $this->resultIds(['q' => 'pineapple']));
        $this->get(route('marketplace.index', ['q' => 'pineapple']))->assertSee('No crops match your search')->assertSee(route('bulk-requests.create'));
    }

    public function test_t04_price_bounds_apply_only_to_the_chosen_unit_and_are_inclusive(): void
    {
        $farmer = $this->farmer();
        $kg = CropListing::factory()->for($farmer, 'farmer')->create(['unit_code' => 'kg', 'price_per_unit' => '45.00']);
        CropListing::factory()->for($farmer, 'farmer')->create(['unit_code' => 'tonne', 'price_per_unit' => '45.00']);
        CropListing::factory()->for($farmer, 'farmer')->create(['unit_code' => 'piece', 'price_per_unit' => '45.00']);
        $kgCheap = CropListing::factory()->for($farmer, 'farmer')->create(['unit_code' => 'kg', 'price_per_unit' => '30.00']);

        $this->assertSame([$kg->id], $this->resultIds(['unit' => 'kg', 'min_price' => '45', 'max_price' => '45']), 'both bounds include the edge');
        $this->assertEqualsCanonicalizing([$kg->id, $kgCheap->id], $this->resultIds(['unit' => 'kg', 'max_price' => '45.00']));
        $this->assertSame([$kgCheap->id], $this->resultIds(['unit' => 'kg', 'max_price' => '৩০']), 'Bangla digits are accepted');
    }

    public function test_t04_a_price_without_unit_or_an_inverted_range_shows_errors_and_no_results(): void
    {
        CropListing::factory()->count(3)->create();

        $this->get(route('marketplace.index', ['max_price' => '45']))
            ->assertOk()
            ->assertSee('Choose a unit to filter by price.')
            ->assertSee('No results until the filters are fixed')
            ->assertSee('value="45"', false) // what was typed stays in the form
            ->assertViewHas('listings', fn ($listings) => $listings->total() === 0);

        $this->get(route('marketplace.index', ['unit' => 'kg', 'min_price' => '50', 'max_price' => '40']))
            ->assertSee('The highest price must be at least the lowest price.')
            ->assertViewHas('listings', fn ($listings) => $listings->total() === 0);

        $this->get(route('marketplace.index', ['unit' => 'kg', 'max_price' => '1e3']))->assertSee('Enter the price as a plain number');
        $this->get(route('marketplace.index', ['quality' => 'organic']))->assertSee('Choose a quality from the list.');
        $this->get(route('marketplace.index', ['unit' => 'kg', 'max_price' => '1000001']))->assertSee('The price cannot be more than');
    }

    public function test_unknown_query_parameters_never_widen_the_results(): void
    {
        $farmer = $this->farmer();
        $visible = CropListing::factory()->for($farmer, 'farmer')->create();
        CropListing::factory()->for($farmer, 'farmer')->unpublished()->create();

        $this->assertSame([$visible->id], $this->resultIds(['status' => 'unpublished', 'farmer_id' => $farmer->id, 'with_trashed' => 1]));
    }

    public function test_t05_existing_listings_become_unspecified_and_old_forms_keep_working(): void
    {
        // A row inserted the way F1 stored it before F2 (no quality_grade column value given).
        $farmer = $this->farmer();
        $id = DB::table('crop_listings')->insertGetId([
            'farmer_id' => $farmer->id, 'crop_name' => 'Old potato', 'quality_description' => 'Sorted by hand, big size.',
            'quantity' => '100', 'unit_code' => 'kg', 'price_per_unit' => '30', 'harvest_date' => $this->daysFromToday(-3),
            'public_area' => 'Bogura', 'status' => 'published', 'published_at' => now(), 'version' => 1,
            'submission_token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacy = CropListing::find($id);
        $this->assertSame('unspecified', $legacy->quality_grade, 'not guessed from the text');
        $this->assertSame('Sorted by hand, big size.', $legacy->quality_description);

        // An edit form that does not send the field keeps the current grade; an explicit choice is saved.
        $graded = $this->lot($farmer, ['quality_grade' => 'mixed']);
        $graded->photos()->delete();
        Storage::fake('local');
        $form = fn (CropListing $listing, array $extra = []) => array_merge([
            'operation' => 'save', 'version' => $listing->version, 'crop_name' => $listing->crop_name,
            'quality_description' => $listing->quality_description, 'harvest_date' => $listing->harvest_date->toDateString(),
            'quantity' => '800', 'unit_code' => 'kg', 'price_per_unit' => '40', 'district' => 'Bogura', 'public_area' => $listing->public_area,
            'delivery_options' => ['pickup'], 'photos' => [UploadedFile::fake()->image('a.jpg', 640, 400)],
        ], $extra);

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $graded), $form($graded))->assertRedirect();
        $this->assertSame('mixed', $graded->fresh()->quality_grade);

        $graded = $graded->fresh();
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $graded), $form($graded, ['quality_grade' => 'sorted', 'photos' => []]))->assertRedirect();
        $this->assertSame('sorted', $graded->fresh()->quality_grade);
        $this->assertSame([$graded->id], $this->resultIds(['quality' => 'sorted']));

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $graded->fresh()), $form($graded->fresh(), ['quality_grade' => 'premium', 'photos' => []]))
            ->assertSessionHasErrors('quality_grade');
    }

    public function test_t05_a_new_listing_without_a_grade_is_unspecified_and_with_one_is_saved(): void
    {
        Storage::fake('local');
        $farmer = $this->farmer();
        $form = fn (array $extra = []) => array_merge([
            'submission_token' => (string) Str::uuid(), 'crop_name' => 'Potato', 'quality_description' => 'Medium size, no rot.',
            'harvest_date' => $this->daysFromToday(-1), 'quantity' => '500', 'unit_code' => 'kg', 'price_per_unit' => '40',
            'district' => 'Bogura', 'public_area' => 'Bogura', 'delivery_options' => ['pickup'], 'photos' => [UploadedFile::fake()->image('p.jpg', 640, 400)],
        ], $extra);

        $this->actingAs($farmer)->post(route('farmer.listings.store'), $form())->assertRedirect();
        $this->actingAs($farmer)->post(route('farmer.listings.store'), $form(['quality_grade' => 'sorted']))->assertRedirect();

        $this->assertSame(['unspecified', 'sorted'], CropListing::orderBy('id')->pluck('quality_grade')->all());
    }

    public function test_t06_the_filter_follows_the_structured_grade_not_the_text(): void
    {
        $farmer = $this->farmer();
        $saysSorted = CropListing::factory()->for($farmer, 'farmer')->create(['quality_grade' => 'mixed', 'quality_description' => 'Sorted, premium']);
        $sorted = CropListing::factory()->for($farmer, 'farmer')->create(['quality_grade' => 'sorted', 'quality_description' => 'Mixed sizes']);

        $this->assertSame([$sorted->id], $this->resultIds(['quality' => 'sorted']));
        $this->assertSame([$saysSorted->id], $this->resultIds(['quality' => 'mixed']));
        $this->get(route('marketplace.show', $saysSorted))->assertSee('Sorted, premium')->assertSee('Mixed lot');
    }

    public function test_unspecified_filter_finds_only_ungraded_lots(): void
    {
        $farmer = $this->farmer();
        $none = CropListing::factory()->for($farmer, 'farmer')->create();
        CropListing::factory()->for($farmer, 'farmer')->create(['quality_grade' => 'sorted']);

        $this->assertSame([$none->id], $this->resultIds(['quality' => 'unspecified']));
    }

    public function test_active_filter_chips_remove_one_filter_and_unit_takes_prices_with_it(): void
    {
        $this->get(route('marketplace.index', ['q' => 'potato', 'unit' => 'kg', 'max_price' => '45']))
            ->assertOk()
            ->assertSee(e(route('marketplace.index', ['unit' => 'kg', 'max_price' => '45'])), false)  // remove crop
            ->assertSee(e(route('marketplace.index', ['q' => 'potato'])), false);                   // remove unit + price
    }

    public function test_the_search_page_works_in_bangla(): void
    {
        CropListing::factory()->create(['quality_grade' => 'sorted', 'price_per_unit' => '40.00']);

        $this->withSession(['locale' => 'bn'])->get(route('marketplace.index', ['quality' => 'sorted']))
            ->assertOk()
            ->assertSee('ফসল খুঁজুন')
            ->assertSee('বাছাই করা লট');
    }

    public function test_the_search_uses_the_same_number_of_queries_for_1_or_12_cards(): void
    {
        $filters = ['q' => 'potato', 'unit' => 'kg', 'max_price' => '50'];
        CropListing::factory()->withPhotos()->create(['crop_name' => 'Potato']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('marketplace.index', $filters))->assertOk();
        $one = count(DB::getQueryLog());

        CropListing::factory()->count(11)->withPhotos()->create(['crop_name' => 'Potato']);
        DB::flushQueryLog();
        $this->get(route('marketplace.index', $filters))->assertOk();
        $twelve = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($one, $twelve);
    }

    public function test_guests_and_buyers_see_the_bulk_request_entry_points(): void
    {
        $this->get(route('marketplace.index'))->assertSee(route('bulk-requests.index'))->assertSee(route('bulk-requests.create'));
        $this->actingAs(User::factory()->withRoles(Role::BUYER)->create())->get(route('marketplace.index'))->assertSee('Post a bulk request');
    }
}
