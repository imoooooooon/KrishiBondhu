<?php

namespace Tests\Feature\Negotiations;

use App\Models\CropListing;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\CropListings\CropListingHelpers;
use Tests\TestCase;

/**
 * F3 spec §9, §12, §17 T01–T02: the farmer's bulk offer settings on a crop listing (public threshold, private
 * minimum), their validation, old forms and old listings, privacy, and the terms revision.
 */
class CropBulkSettingsTest extends TestCase
{
    use CropListingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** The new edit form: the bulk section is present (hidden marker) and the box is ticked or not. */
    private function bulkForm(CropListing $listing, ?array $bulk, array $overrides = []): array
    {
        $fields = ['bulk_settings' => '1'];
        if ($bulk !== null) {
            $fields += ['accepts_bulk_offers' => '1', 'bulk_min_quantity' => $bulk[0], 'bulk_min_unit_price' => $bulk[1]];
        }

        return $this->editForm($listing->fresh(), array_merge($fields, $overrides));
    }

    public function test_t01_enable_keep_on_unrelated_edits_and_disable(): void
    {
        $farmer = $this->farmer();
        $listing = $this->listingFor($farmer); // ৳35/kg, 250 kg, no bulk settings (like every pre-F3 listing)
        $this->assertFalse($listing->acceptsBulkOffers());

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['৫০', '30.50']))
            ->assertSessionHasNoErrors();
        $fresh = $listing->fresh();
        $this->assertSame(['50.000', '30.50'], [$fresh->bulk_min_quantity, $fresh->bulk_min_unit_price], 'Bangla digits are accepted');

        // An unrelated edit with the new form (box still ticked) keeps them.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '30.50'], ['crop_name' => 'Potato — Diamant (sorted)']))
            ->assertSessionHasNoErrors();
        // An unrelated edit from an OLDER form without the bulk section also keeps them.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->editForm($listing->fresh(), ['public_area' => 'Sherpur, Bogura']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['50.000', '30.50'], [$listing->fresh()->bulk_min_quantity, $listing->fresh()->bulk_min_unit_price]);

        // Unticking clears both, even if a forged request still sends values.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing),
            $this->bulkForm($listing, null, ['bulk_min_quantity' => '60', 'bulk_min_unit_price' => '20']))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$listing->fresh()->bulk_min_quantity, $listing->fresh()->bulk_min_unit_price]);
    }

    public function test_t01_a_new_listing_can_accept_bulk_offers_and_an_old_one_stays_fixed_price(): void
    {
        $farmer = $this->farmer();
        $this->actingAs($farmer)->post(route('farmer.listings.store'), $this->validForm([
            'bulk_settings' => '1', 'accepts_bulk_offers' => '1', 'bulk_min_quantity' => '50', 'bulk_min_unit_price' => '32',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('32.00', CropListing::latest('id')->first()->bulk_min_unit_price);

        $legacy = $this->listingFor($farmer);
        $this->actingAs($this->buyer())->get(route('marketplace.show', $legacy))->assertOk()->assertDontSee('Make a bulk offer');
        $this->assertDatabaseMissing('crop_listings', ['id' => $legacy->id, 'bulk_min_unit_price' => '0.00']);
    }

    public function test_t02_invalid_combinations_never_persist(): void
    {
        $farmer = $this->farmer();
        $listing = $this->listingFor($farmer); // ৳35.00

        $cases = [
            'half configured' => [['50', ''], 'bulk_min_unit_price'],
            'zero quantity' => [['0', '30'], 'bulk_min_quantity'],
            'zero price' => [['50', '0'], 'bulk_min_unit_price'],
            'minimum above the price' => [['50', '35.01'], 'bulk_min_unit_price'],
            'too many decimals' => [['50.0001', '30'], 'bulk_min_quantity'],
            'comma' => [['50', '3,000'], 'bulk_min_unit_price'],
        ];
        foreach ($cases as $name => [$bulk, $field]) {
            $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, $bulk))
                ->assertSessionHasErrors($field, null, 'default');
            $this->assertNull($listing->fresh()->bulk_min_quantity, $name);
        }

        // Equal to the price is allowed.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '35']))->assertSessionHasNoErrors();
    }

    public function test_t02_a_piece_threshold_must_be_whole_and_a_price_cut_below_the_minimum_is_refused(): void
    {
        $farmer = $this->farmer();
        $listing = CropListing::factory()->for($farmer, 'farmer')->withPhotos()->create(['unit_code' => 'piece', 'quantity' => '400', 'price_per_unit' => '40']);
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50.5', '30']))->assertSessionHasErrors('bulk_min_quantity');
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '30']))->assertSessionHasNoErrors();

        // Lowering the price below the saved minimum: refused from an old form (keeps the settings)...
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->editForm($listing->fresh(), ['price_per_unit' => '29']))
            ->assertSessionHasErrors('price_per_unit');
        // ...and from the new form unless the minimum is lowered too, or bulk offers are turned off in the same edit.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '30'], ['price_per_unit' => '29']))
            ->assertSessionHasErrors('bulk_min_unit_price');
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '28'], ['price_per_unit' => '29']))
            ->assertSessionHasNoErrors();
        $this->assertSame(['29.00', '28.00'], [$listing->fresh()->price_per_unit, $listing->fresh()->bulk_min_unit_price]);
    }

    public function test_t02_another_farmer_cannot_change_the_settings_and_the_database_refuses_bad_rows(): void
    {
        $listing = $this->listingFor($this->farmer());
        $this->actingAs($this->farmer())->patch(route('farmer.listings.update', $listing), $this->bulkForm($listing, ['50', '30']))->assertNotFound();
        $this->assertNull($listing->fresh()->bulk_min_quantity);

        // CHECK constraints: both or neither, minimum <= price.
        foreach ([['bulk_min_quantity' => '50'], ['bulk_min_quantity' => '50', 'bulk_min_unit_price' => '99']] as $bad) {
            try {
                DB::table('crop_listings')->where('id', $listing->id)->update($bad);
                $this->fail('the database accepted '.json_encode($bad));
            } catch (QueryException $e) {
                $this->assertStringContainsString('crop_listings_bulk_check', $e->getMessage());
            }
        }
    }

    public function test_the_private_minimum_is_only_on_the_owners_pages(): void
    {
        $farmer = $this->farmer();
        $listing = CropListing::factory()->for($farmer, 'farmer')->withPhotos()->withBulk('50.000', '31.37')->create(['price_per_unit' => '40']);

        $this->get(route('marketplace.show', $listing))->assertOk()->assertSee('Bulk offers from 50 kg')->assertDontSee('31.37')->assertDontSee('lowest bulk price');
        $this->actingAs($this->buyer())->get(route('marketplace.show', $listing))->assertDontSee('31.37')->assertDontSee('31.4');
        $this->get(route('marketplace.index'))->assertDontSee('31.37');
        $this->assertArrayNotHasKey('bulk_min_unit_price', $listing->fresh()->toArray());
        $this->assertStringNotContainsString('31.37', $listing->fresh()->toJson());

        $this->actingAs($farmer)->get(route('farmer.listings.show', $listing))->assertSee('31.37')->assertSee('Only you can see this minimum price.');
        $this->actingAs($farmer)->get(route('farmer.listings.edit', $listing))->assertSee('value="31.37"', false);
    }

    public function test_the_terms_revision_moves_only_for_terms_a_negotiation_depends_on(): void
    {
        $farmer = $this->farmer();
        $listing = $this->listingFor($farmer);
        $this->assertSame(1, $listing->fresh()->terms_revision);

        // Text-only edit: same revision (the version still goes up, as always).
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->editForm($listing->fresh(), ['quality_description' => 'Washed and dried.']));
        $this->assertSame([1, 2], [$listing->fresh()->terms_revision, $listing->fresh()->version]);
        // The same price written differently ("35" vs the stored "35.00") is not a change.
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->editForm($listing->fresh(), ['price_per_unit' => '35']));
        $this->assertSame(1, $listing->fresh()->terms_revision);

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), $this->editForm($listing->fresh(), ['price_per_unit' => '36']));
        $this->assertSame(2, $listing->fresh()->terms_revision);
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $listing), ['operation' => 'unpublish', 'version' => $listing->fresh()->version]);
        $this->assertSame(3, $listing->fresh()->terms_revision);
    }
}
