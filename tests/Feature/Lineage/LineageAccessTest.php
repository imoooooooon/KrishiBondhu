<?php

namespace Tests\Feature\Lineage;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F8 spec §17 A07–A08: the family tree is private farm data. */
class LineageAccessTest extends TestCase
{
    use LineageHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a07_another_farmers_tree_and_animals_stay_hidden(): void
    {
        $karim = $this->farmer();
        $salma = $this->farmer();
        $karimCalf = $this->cow($karim, 20, ['nickname' => 'KarimCalf', 'father_details' => 'Karim semen S-99']);
        $karimCow = $this->cow($karim, 1650, ['nickname' => 'KarimCow']);
        $salmaCalf = $this->cow($salma, 20);
        $this->cow($salma, 1500, ['nickname' => 'SalmaCow']);

        $this->actingAs($salma)->get(route('cattle.family-tree', $karimCalf))->assertNotFound();
        $this->actingAs($salma)->get(route('cattle.family-tree', [$karimCalf, 'edit' => 'parents']))->assertNotFound();
        $this->putParents($salma, $karimCalf, 'clear', 'clear')->assertNotFound();
        $this->assertSame('Karim semen S-99', $karimCalf->fresh()->father_details);

        // Salma submits Karim's cow (by number and by KB ID) for her own calf: one generic message, no link.
        foreach ([['link', $karimCow->id], ['kb', $karimCow->displayId()]] as $command) {
            $this->putParents($salma, $salmaCalf, $command)->assertSessionHasErrors(['mother' => 'Choose an available animal from your herd.']);
        }
        $this->assertNull($salmaCalf->fresh()->mother_id);

        // Her picker lists only her own animals (fresh session: her rejected input above is not shown back).
        $this->flushSession();
        $this->actingAs($salma)->get(route('cattle.family-tree', [$salmaCalf, 'edit' => 'parents']))->assertOk()
            ->assertSee('SalmaCow')->assertDontSee('KarimCow')->assertDontSee('KarimCalf')->assertDontSee($karimCow->displayId());
    }

    public function test_a08_guests_non_farmers_and_dual_role_farmers(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);

        $this->get(route('cattle.family-tree', $calf))->assertRedirect(route('login'));
        $this->put(route('cattle.parents.update', $calf), ['version' => 1])->assertRedirect(route('login'));

        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $this->actingAs($buyer)->get(route('cattle.family-tree', $calf))->assertForbidden();
        $this->actingAs($buyer)->put(route('cattle.parents.update', $calf), $this->parentForm($calf, 'clear'))->assertForbidden();

        $dual = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $this->actingAs($dual)->get(route('cattle.family-tree', $calf))->assertNotFound();
        $own = $this->cow($dual, 20);
        $this->actingAs($dual)->get(route('cattle.family-tree', $own))->assertOk();

        $admin = User::factory()->withRoles(Role::ADMIN)->create();
        $this->actingAs($admin)->get(route('cattle.family-tree', $calf))->assertForbidden();
    }

    public function test_a08_a_put_without_the_csrf_token_changes_nothing(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20, ['father_details' => 'AI bull']);

        // Laravel switches CSRF checks off in tests; keep them on here, like a real browser request (same as F1's test).
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), $this->parentForm($calf, 'clear', 'clear'))
            ->assertStatus(419);
        $this->assertSame('AI bull', $calf->fresh()->father_details);
    }

    public function test_a18_farmer_text_is_shown_as_plain_text(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20, ['father_details' => '<script>alert(1)</script> "S-12" & co']);

        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
