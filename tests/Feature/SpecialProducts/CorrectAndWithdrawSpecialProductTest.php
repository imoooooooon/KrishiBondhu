<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\SpecialProduct;
use App\Services\CropListingPhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Issue #71: a contributor corrects or withdraws their own special product; stale pages never overwrite newer data. */
class CorrectAndWithdrawSpecialProductTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);
    }

    private function recordWithPhoto($contributor): SpecialProduct
    {
        $this->actingAs($contributor)->post(route('contributor.special-products.store'), $this->validForm([
            'photo' => UploadedFile::fake()->image('ilish.jpg', 800, 450),
        ]))->assertSessionHasNoErrors();

        return SpecialProduct::sole();
    }

    public function test_a_correction_changes_the_text_and_price_and_raises_the_version(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create();

        $this->actingAs($contributor)->get(route('contributor.special-products.edit', $special))->assertOk()
            ->assertSee('Correct a special product')->assertSee('Huge hilsa at the ghat today');

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, [
            'title' => 'মাওয়ায় ৩ কেজির ইলিশ', 'unit_price' => '৪২০০', 'story' => 'Price came down by noon.',
        ]))->assertRedirect(route('special-products.show', $special));

        $fresh = $special->fresh();
        $this->assertSame(['মাওয়ায় ৩ কেজির ইলিশ', '4200.00', 'Price came down by noon.', 2], [$fresh->title, $fresh->unit_price, $fresh->story, $fresh->version]);
    }

    public function test_the_market_and_day_cannot_be_changed_by_a_correction(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create();
        $marketId = $special->market_id;

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, [
            'title' => 'A corrected headline', 'market_id' => $this->mawaGhat()->id, 'seen_on' => '2020-01-01',
        ]))->assertSessionHasNoErrors();

        $fresh = $special->fresh();
        $this->assertSame($marketId, $fresh->market_id);
        $this->assertSame($special->seen_on->toDateString(), $fresh->seen_on->toDateString());
    }

    public function test_saving_without_a_change_is_refused(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create();

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, ['unit_price' => '4500']))
            ->assertSessionHasErrors('title');

        $this->assertSame(1, $special->fresh()->version);
    }

    public function test_a_correction_from_an_old_tab_is_refused_with_409_and_changes_nothing(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create(['version' => 2]);

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, [
            'version' => 1, 'title' => 'Typed in the old tab',
        ]))->assertStatus(409)->assertSee('This special product changed after you opened it')->assertSee('Typed in the old tab');

        $this->assertSame(['Huge hilsa at the ghat today', 2], [$special->fresh()->title, $special->fresh()->version]);

        $this->actingAs($contributor)->delete(route('contributor.special-products.destroy', $special), [
            'confirm_withdraw' => '1', 'version' => 1, 'withdrawal_reason' => 'From the old tab',
        ])->assertStatus(409);
        $this->assertNotSoftDeleted($special);
    }

    public function test_a_new_photo_replaces_the_old_one_and_a_photo_can_be_removed(): void
    {
        $contributor = $this->contributor();
        $special = $this->recordWithPhoto($contributor);
        $oldPaths = $special->photoPaths();
        $disk = Storage::disk(CropListingPhotoService::DISK);

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, [
            'photo' => UploadedFile::fake()->image('better.jpg', 1000, 500),
        ]))->assertSessionHasNoErrors();

        $fresh = $special->fresh();
        $this->assertSame(1000, $fresh->photo_width);
        foreach ($oldPaths as $path) {
            $disk->assertMissing($path);
        }
        $disk->assertExists($fresh->photo_path);

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($fresh, ['remove_photo' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($special->fresh()->hasPhoto());
        $this->assertSame([], $disk->allFiles());
    }

    public function test_a_stale_correction_keeps_the_newer_photo_and_deletes_its_own_upload(): void
    {
        $contributor = $this->contributor();
        $special = $this->recordWithPhoto($contributor);
        $special->forceFill(['version' => 2])->save();

        $this->actingAs($contributor)->patch(route('contributor.special-products.update', $special), $this->editForm($special, [
            'version' => 1, 'photo' => UploadedFile::fake()->image('stale.jpg', 600, 300),
        ]))->assertStatus(409);

        $this->assertSame($special->photoPaths(), $special->fresh()->photoPaths());
        $this->assertCount(2, Storage::disk(CropListingPhotoService::DISK)->allFiles());
    }

    public function test_withdrawing_needs_confirmation_and_a_reason(): void
    {
        $contributor = $this->contributor();
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->create();

        $this->actingAs($contributor)->get(route('contributor.special-products.edit', [$special, 'confirm' => 'withdraw']))
            ->assertOk()->assertSee('Withdraw this special product?');

        $this->actingAs($contributor)->delete(route('contributor.special-products.destroy', $special), ['version' => 1, 'withdrawal_reason' => 'Wrong market'])
            ->assertSessionHasErrors('confirm_withdraw');
        $this->actingAs($contributor)->delete(route('contributor.special-products.destroy', $special), ['confirm_withdraw' => '1', 'version' => 1, 'withdrawal_reason' => 'no'])
            ->assertSessionHasErrors('withdrawal_reason');

        $this->assertNotSoftDeleted($special);
    }

    public function test_a_withdrawn_special_product_and_its_photo_disappear_but_stay_in_the_database(): void
    {
        $contributor = $this->contributor();
        $special = $this->recordWithPhoto($contributor);
        $photoUrl = $special->photoUrl('display');

        $this->actingAs($contributor)->delete(route('contributor.special-products.destroy', $special), [
            'confirm_withdraw' => '1', 'version' => 1, 'withdrawal_reason' => 'Recorded it twice.',
        ])->assertRedirect(route('contributor.special-products.index'));

        $this->assertSoftDeleted($special);
        $trashed = SpecialProduct::withTrashed()->find($special->id);
        $this->assertSame(['Recorded it twice.', 2], [$trashed->withdrawal_reason, $trashed->version]);

        $this->get(route('special-products.show', $special))->assertNotFound();
        $this->get($photoUrl)->assertNotFound();
        $this->actingAs($contributor)->get(route('contributor.special-products.index'))->assertDontSee('Huge hilsa');
        $this->assertSame(0, SpecialProduct::breaking()->count());
    }
}
