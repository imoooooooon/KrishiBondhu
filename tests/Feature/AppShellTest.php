<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The page shell chosen by <x-layouts.app> (docs/design-system.md §5.1–5.3): public header for visitors and the
 * landing page, the app shell (sidebar by role) when signed in, and the embedded layout inside a popup.
 */
class AppShellTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$slugs): User
    {
        foreach ($slugs as $slug) {
            Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst(str_replace('-', ' ', $slug))]);
        }

        return User::factory()->withRoles(...$slugs)->create();
    }

    /** Only the sidebar's markup, so links elsewhere on the page do not count. */
    private function sidebar(TestResponse $response): string
    {
        preg_match('/<aside class="sidebar".*?<\/aside>/s', $response->getContent(), $match);
        $this->assertNotEmpty($match, 'The page has no app shell sidebar.');

        return $match[0];
    }

    public function test_visitors_get_the_public_header_and_no_sidebar_or_popup(): void
    {
        $this->get(route('marketplace.index'))->assertOk()
            ->assertSee('class="site-header"', false)
            ->assertDontSee('data-app-shell', false)
            ->assertDontSee('data-popup-dialog', false);
    }

    public function test_the_landing_page_keeps_the_public_header_when_signed_in(): void
    {
        $this->actingAs($this->userWith(Role::FARMER))->get(route('home'))->assertOk()
            ->assertSee('class="site-header"', false)
            ->assertDontSee('data-app-shell', false);
    }

    public function test_the_website_opens_on_the_landing_page_signed_out_or_in(): void
    {
        $this->get('/')->assertOk()->assertViewIs('home');
        $this->actingAs($this->userWith(Role::BUYER))->get('/')->assertOk()->assertViewIs('home');
    }

    public function test_both_logos_in_the_app_shell_lead_to_the_landing_page(): void
    {
        $page = $this->actingAs($this->userWith(Role::FARMER))->get(route('dashboard'))->assertOk()->getContent();

        foreach (['sidebar__brand', 'topbar__brand'] as $logo) {
            $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('home'), '/').'" class="'.$logo.'"/', $page);
        }
    }

    public function test_the_landing_page_shows_the_motto_with_its_english_meaning_on_the_english_page(): void
    {
        $motto = 'মাঠে ফলাও সোনার ধান, ঘামের পাবে ন্যায্য দাম — কৃষকের বন্ধু, সারা বছর।';
        $meaning = 'Grow golden paddy in your fields, and get a fair price for your sweat.';
        $this->get(route('home'))->assertSee($motto)->assertSee($meaning);

        $farmer = $this->userWith(Role::FARMER);
        $farmer->update(['locale' => 'bn']);
        $this->actingAs($farmer)->get(route('home'))->assertSee($motto)->assertDontSee($meaning);
    }

    public function test_signed_in_pages_use_the_app_shell_with_the_popup_frame(): void
    {
        $this->actingAs($this->userWith(Role::BUYER))->get(route('marketplace.index'))->assertOk()
            ->assertSee('data-app-shell', false)
            ->assertSee('data-popup-dialog', false)
            ->assertDontSee('class="site-header"', false);
    }

    public function test_the_sidebar_shows_only_the_workspaces_of_the_roles_held(): void
    {
        $buyer = $this->sidebar($this->actingAs($this->userWith(Role::BUYER))->get(route('dashboard')));
        $this->assertStringContainsString(route('marketplace.index'), $buyer);
        $this->assertStringContainsString(route('orders.index'), $buyer);
        foreach (['farmer.listings.index', 'cattle.index', 'seller.products.index', 'contributor.prices.index', 'vet.visit-requests.index', 'worker.groups.index', 'admin.complaints.index', 'bookings.index'] as $route) {
            $this->assertStringNotContainsString('href="'.route($route).'"', $buyer, $route.' is shown to a buyer');
        }

        $farmer = $this->sidebar($this->actingAs($this->userWith(Role::FARMER))->get(route('dashboard')));
        $this->assertStringContainsString('href="'.route('farmer.listings.index').'"', $farmer);
        $this->assertStringContainsString('href="'.route('cattle.index').'"', $farmer);
        $this->assertStringContainsString('href="'.route('bookings.index').'"', $farmer);
        $this->assertStringNotContainsString('href="'.route('seller.products.index').'"', $farmer);

        $seller = $this->sidebar($this->actingAs($this->userWith(Role::SELLER))->get(route('dashboard')));
        $this->assertStringContainsString('href="'.route('seller.products.index').'"', $seller);

        $contributor = $this->sidebar($this->actingAs($this->userWith(Role::PRICE_CONTRIBUTOR))->get(route('dashboard')));
        $this->assertStringContainsString('href="'.route('contributor.special-products.index').'"', $contributor);

        $admin = $this->sidebar($this->actingAs($this->userWith(Role::ADMIN))->get(route('dashboard')));
        $this->assertStringContainsString('href="'.route('admin.complaints.index').'"', $admin);

        $worker = $this->sidebar($this->actingAs($this->userWith(Role::WORKER))->get(route('dashboard')));
        $this->assertStringContainsString('href="'.route('worker.groups.index').'"', $worker);
        $this->assertStringNotContainsString('href="'.route('farmer.listings.index').'"', $worker);
    }

    public function test_the_sidebar_marks_the_current_page(): void
    {
        $sidebar = $this->sidebar($this->actingAs($this->userWith(Role::FARMER))->get(route('farmer.listings.index')));

        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('farmer.listings.index'), '/').'" class="side-nav__link"\s+aria-current="page"/', $sidebar);
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
    }

    public function test_a_page_loaded_in_a_popup_is_embedded_without_shell(): void
    {
        $farmer = $this->userWith(Role::FARMER);

        foreach ([['X-KB-Embed' => '1'], ['Sec-Fetch-Dest' => 'iframe']] as $headers) {
            $this->actingAs($farmer)->withHeaders($headers)->get(route('cattle.create'))->assertOk()
                ->assertSee('is-embedded', false)
                ->assertSee('action="'.route('cattle.store').'"', false)
                ->assertDontSee('data-app-shell', false)
                ->assertDontSee('class="site-header"', false)
                ->assertDontSee('data-popup-dialog', false);
        }
    }

    public function test_the_saved_message_is_marked_so_a_popup_can_carry_it(): void
    {
        $this->actingAs($this->userWith(Role::FARMER))->withSession(['status' => 'Listing saved.'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-flash', false)
            ->assertSee('Listing saved.');
    }

    public function test_the_dashboard_shows_what_needs_attention_and_quick_actions_for_the_roles_held(): void
    {
        $this->actingAs($this->userWith(Role::FARMER))->get(route('dashboard'))->assertOk()
            ->assertSee('Needs your attention')
            ->assertSee('Nothing is waiting for your answer.')
            ->assertSee('New crop orders')
            ->assertSee(route('farmer.listings.create'), false)
            ->assertSee(route('breeding-check.create'), false);

        $this->actingAs($this->userWith(Role::BUYER))->get(route('dashboard'))->assertOk()
            ->assertSee(route('bulk-requests.create'), false)
            ->assertDontSee('New crop orders')
            ->assertDontSee(route('farmer.listings.create'), false);
    }

    public function test_the_shell_renders_in_bangla(): void
    {
        $farmer = $this->userWith(Role::FARMER);
        $farmer->update(['locale' => 'bn']);

        $sidebar = $this->sidebar($this->actingAs($farmer)->get(route('dashboard'))->assertOk()->assertSee('আপনার মনোযোগ দরকার'));
        $this->assertStringContainsString('আমার খামার', $sidebar);
        $this->assertStringNotContainsString('My farm', $sidebar);
    }
}
