<?php

namespace Tests\Feature\BulkRequests;

use App\Models\BulkRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F2 spec §17 T07–T09 for posting a request, and the My requests list. */
class PostBulkRequestTest extends TestCase
{
    use BulkRequestHelpers, RefreshDatabase;

    public function test_any_signed_in_account_can_post_and_is_sent_to_the_request(): void
    {
        foreach ([Role::BUYER, Role::FARMER, Role::WORKER] as $role) {
            $user = User::factory()->withRoles($role)->create();
            $this->actingAs($user)->get(route('bulk-requests.create'))->assertOk()->assertSee('Post request');

            $response = $this->actingAs($user)->post(route('bulk-requests.store'), $this->requestForm());
            $request = BulkRequest::query()->ownedBy($user)->sole();
            $response->assertRedirect(route('bulk-requests.show', $request))->assertSessionHas('status');
            $this->assertSame(BulkRequest::STATUS_OPEN, $request->status);
            $this->assertSame(1, $request->version);
        }
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get(route('bulk-requests.index'))->assertRedirect(route('login'));
        $this->get(route('bulk-requests.create'))->assertRedirect(route('login'));
        $this->post(route('bulk-requests.store'), $this->requestForm())->assertRedirect(route('login'));
        $this->assertSame(0, BulkRequest::count());
    }

    public function test_the_server_sets_the_owner_and_status_not_the_form(): void
    {
        $buyer = $this->buyer();
        $other = $this->buyer();

        $this->actingAs($buyer)->post(route('bulk-requests.store'), $this->requestForm([
            'buyer_id' => $other->id, 'status' => 'awarded', 'version' => 99,
        ]))->assertRedirect();

        $request = BulkRequest::sole();
        $this->assertSame($buyer->id, $request->buyer_id);
        $this->assertSame('open', $request->status);
        $this->assertSame(1, $request->version);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidForms(): iterable
    {
        yield 'zero quantity' => [['quantity' => '0'], 'quantity'];
        yield 'negative quantity' => [['quantity' => '-5'], 'quantity'];
        yield 'four decimals' => [['quantity' => '1.2345'], 'quantity'];
        yield 'exponent' => [['quantity' => '5e2'], 'quantity'];
        yield 'comma' => [['quantity' => '1,000'], 'quantity'];
        yield 'over the limit' => [['quantity' => '1000001'], 'quantity'];
        yield 'half a piece' => [['quantity' => '2.5', 'unit_code' => 'piece'], 'quantity'];
        yield 'unknown unit' => [['unit_code' => 'maund'], 'unit_code'];
        yield 'unknown sorting' => [['wanted_grade' => 'unspecified'], 'wanted_grade'];
        yield 'unknown delivery' => [['delivery_method' => 'drone'], 'delivery_method'];
        yield 'past date' => [['needed_by' => '2020-01-01'], 'needed_by'];
        yield 'impossible date' => [['needed_by' => '2026-02-30'], 'needed_by'];
        yield 'too far ahead' => [['needed_by' => '2099-01-01'], 'needed_by'];
        yield 'zero target price' => [['target_price' => '0'], 'target_price'];
        yield 'three decimals price' => [['target_price' => '42.505'], 'target_price'];
        yield 'one-letter crop' => [['crop_name' => 'A'], 'crop_name'];
        yield 'long notes' => [['notes' => str_repeat('x', 501)], 'notes'];
        yield 'no token' => [['submission_token' => ''], 'submission_token'];
    }

    #[DataProvider('invalidForms')]
    public function test_t08_invalid_values_are_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->buyer())->from(route('bulk-requests.create'))
            ->post(route('bulk-requests.store'), $this->requestForm($overrides))
            ->assertRedirect(route('bulk-requests.create'))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, BulkRequest::count());
    }

    public function test_t08_boundaries_and_bangla_digits_are_accepted(): void
    {
        $buyer = $this->buyer();

        $this->actingAs($buyer)->post(route('bulk-requests.store'), $this->requestForm([
            'quantity' => '৫০০.২৫', 'target_price' => '৪২.৫০', 'needed_by' => $this->daysFromToday(0),
            'wanted_grade' => '', 'notes' => '',
        ]))->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post(route('bulk-requests.store'), $this->requestForm([
            'quantity' => '1000000', 'unit_code' => 'piece', 'target_price' => '1000000', 'needed_by' => $this->daysFromToday(BulkRequest::MAX_DAYS_AHEAD),
        ]))->assertSessionHasNoErrors();

        [$first, $second] = BulkRequest::orderBy('id')->get()->all();
        $this->assertSame('500.250', (string) $first->quantity);
        $this->assertSame('42.50', (string) $first->target_price);
        $this->assertNull($first->wanted_grade);
        $this->assertNull($first->notes);
        $this->assertSame('1000000.000', (string) $second->quantity);
    }

    public function test_t09_the_same_form_twice_posts_once_and_a_reused_token_with_other_terms_is_refused(): void
    {
        $buyer = $this->buyer();
        $form = $this->requestForm();

        $this->actingAs($buyer)->post(route('bulk-requests.store'), $form)->assertRedirect();
        $this->actingAs($buyer)->post(route('bulk-requests.store'), $form)
            ->assertRedirect(route('bulk-requests.show', BulkRequest::sole()))
            ->assertSessionHas('status', 'This request was already posted from your earlier submission. Nothing was posted twice.');

        $this->actingAs($buyer)->post(route('bulk-requests.store'), array_merge($form, ['quantity' => '900']))
            ->assertSessionHasErrors('submission_token');
        $this->assertSame(1, BulkRequest::count());
        $this->assertSame('500.000', (string) BulkRequest::sole()->quantity);

        // Another buyer may use the same token value: tokens are per account.
        $this->actingAs($this->buyer())->post(route('bulk-requests.store'), $form)->assertRedirect();
        $this->assertSame(2, BulkRequest::count());
    }

    public function test_my_requests_lists_only_my_requests_with_offer_counts(): void
    {
        $buyer = $this->buyer();
        $mine = $this->openRequest($buyer, ['crop_name' => 'My potato']);
        $this->openRequest(null, ['crop_name' => 'Someone else onion']);
        $this->offer($mine, $this->lot($this->farmer()));

        $this->actingAs($buyer)->get(route('bulk-requests.index'))
            ->assertOk()
            ->assertViewHas('view', 'mine')
            ->assertSee('My potato')
            ->assertSee('1 offer')
            ->assertDontSee('Someone else onion')
            ->assertDontSee('Open requests'); // a buyer without the Farmer role has no farmer tabs
    }

    public function test_a_new_account_sees_an_empty_state(): void
    {
        $this->actingAs($this->buyer())->get(route('bulk-requests.index'))
            ->assertOk()
            ->assertSee('You have not posted a bulk request yet');
    }
}
