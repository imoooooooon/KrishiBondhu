<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F26 slice 2: coming back from the provider. Only the provider's own answer to our server can make an order paid. */
class PaymentResultTest extends TestCase
{
    use PaymentHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePretendStore();
    }

    /** What the provider answers about val_id "val-1": by default this payment, paid in full by card. */
    private function providerSays(Payment $payment, array $changes = []): void
    {
        Http::fake(['sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response(array_merge([
            'status' => 'VALID', 'tran_id' => $payment->reference, 'currency_type' => 'BDT', 'currency_amount' => '517.50', 'risk_level' => '0',
            'bank_tran_id' => 'BANK-9', 'card_type' => 'VISA-Dutch Bangla', 'card_no' => '411111XXXXXX1111',
        ], $changes))]);
    }

    /** The sandbox's real answer to a lookup by our reference, as seen on 2026-12-20 (only the fields that matter). */
    private function lookup(Payment $payment, string $status, string $validationId = ''): array
    {
        return ['status' => $status, 'tran_id' => $payment->reference, 'val_id' => $validationId, 'amount' => $payment->amount,
            'currency_type' => '', 'currency_amount' => '', 'risk_level' => '0', 'APIConnect' => 'DONE'];
    }

    private function comeBack(Payment $payment, string $how = 'success', array $fields = [])
    {
        auth()->logout(); // the browser sends no sign-in cookie with a form posted from another site

        return $this->post(route('payments.callback.'.$how), $fields + ['tran_id' => $payment->reference, 'val_id' => 'val-1', 'status' => 'VALID', 'amount' => '517.50']);
    }

    public function test_a_confirmed_payment_is_saved_as_paid_and_shown_to_the_buyer(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        $this->providerSays($payment);

        $this->comeBack($payment)->assertStatus(303)->assertRedirect(route('payments.show', $payment));

        $payment->refresh();
        $this->assertSame([Payment::STATUS_PAID, 'val-1', 'BANK-9', 'VISA-Dutch Bangla'], [$payment->status, $payment->validation_id, $payment->bank_transaction_id, $payment->method]);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status); // paying does not move the order
        $this->assertStringNotContainsString('1111', json_encode($payment->getAttributes())); // no part of the card number is kept
        $this->actingAs($order->buyer)->get(route('payments.show', $payment))->assertOk()
            ->assertSeeInOrder(['Payment successful', '517.50', 'VISA-Dutch Bangla', $payment->reference])->assertDontSee('Check again');
        Http::assertSent(fn (Request $r) => $r['val_id'] === 'val-1' && $r['store_id'] === 'pretend-store');
    }

    public function test_coming_back_does_not_start_a_session_that_would_sign_the_buyer_out(): void
    {
        $payment = $this->attempt($this->order());
        $this->providerSays($payment);

        foreach (['success', 'fail', 'cancel'] as $how) {
            $this->assertSame([], $this->comeBack($payment, $how)->headers->getCookies());
        }
    }

    public function test_the_success_address_alone_never_makes_an_order_paid(): void
    {
        $payment = $this->attempt($this->order());
        Http::fake(['*' => Http::response(['status' => 'INVALID_TRANSACTION'])]);

        $this->comeBack($payment)->assertRedirect(route('payments.show', $payment));
        $this->comeBack($payment, 'success', ['val_id' => '']);

        $this->assertSame(Payment::STATUS_STARTED, $payment->fresh()->status);
    }

    public function test_the_number_of_another_payment_cannot_be_reused(): void
    {
        $payment = $this->attempt($this->order());
        $this->providerSays($payment, ['tran_id' => 'KBSOMEOTHERPAYMENT']);

        $this->comeBack($payment);

        $this->assertSame(Payment::STATUS_STARTED, $payment->fresh()->status);
    }

    public static function unexpectedAnswers(): array
    {
        return [
            'less money' => [['currency_amount' => '10.00'], 'amount_mismatch'],
            'one paisa less' => [['currency_amount' => '517.49'], 'amount_mismatch'],
            'no amount' => [['currency_amount' => ''], 'amount_mismatch'],
            'another currency' => [['currency_type' => 'USD'], 'amount_mismatch'],
            'marked as risky' => [['risk_level' => '1'], 'risky'],
        ];
    }

    #[DataProvider('unexpectedAnswers')]
    public function test_a_payment_that_does_not_match_waits_for_a_person(array $changes, string $reason): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        $this->providerSays($payment, $changes);

        $this->comeBack($payment);

        $this->assertSame([Payment::STATUS_REVIEW, $reason], [$payment->fresh()->status, $payment->fresh()->failure_code]);
        $this->actingAs($order->buyer)->get(route('payments.show', $payment))->assertSee('This payment must be checked')->assertDontSee('Payment successful');
        $this->post(route('payments.store', $order))->assertSessionHasErrors(['payment' => 'A payment for this order must be checked first. Do not pay again.']);
    }

    public function test_a_second_payment_for_a_paid_order_is_kept_for_a_person(): void
    {
        $order = $this->order();
        $second = $this->attempt($order);
        $this->paidAttempt($order);
        $this->providerSays($second);

        $this->comeBack($second);

        $this->assertSame([Payment::STATUS_REVIEW, 'already_paid'], [$second->fresh()->status, $second->fresh()->failure_code]);
        $this->assertSame(1, $order->payments()->where('status', Payment::STATUS_PAID)->count());
    }

    public function test_the_return_and_the_providers_message_together_count_once(): void
    {
        $payment = $this->attempt($this->order());
        $this->providerSays($payment);

        $this->post(route('payments.ipn'), ['tran_id' => $payment->reference, 'val_id' => 'val-1', 'status' => 'VALID'])->assertOk();
        $paidAt = $payment->fresh()->paid_at;
        $this->travel(5)->minutes();
        $this->comeBack($payment)->assertRedirect(route('payments.show', $payment));
        $this->comeBack($payment, 'fail'); // a late "failed" does not undo it

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertTrue($paidAt->equalTo($payment->fresh()->paid_at));
        Http::assertSentCount(1);
    }

    public function test_failed_and_cancelled_payments_say_so_and_can_be_tried_again(): void
    {
        foreach (['fail' => [Payment::STATUS_FAILED, 'Payment failed'], 'cancel' => [Payment::STATUS_CANCELLED, 'Payment cancelled']] as $how => [$status, $title]) {
            $order = $this->order();
            $payment = $this->attempt($order);

            $this->comeBack($payment, $how, ['status' => strtoupper($how)])->assertStatus(303)->assertRedirect(route('payments.show', $payment));

            $this->assertSame($status, $payment->fresh()->status);
            $this->actingAs($order->buyer)->get(route('payments.show', $payment))->assertOk()
                ->assertSee($title)->assertSee('The order is not paid.')->assertSee(route('payments.store', $order));
        }
    }

    public function test_the_providers_own_message_is_answered_truthfully(): void
    {
        $payment = $this->attempt($this->order());
        $message = fn (array $fields) => $this->post(route('payments.ipn'), $fields + ['tran_id' => $payment->reference]);

        $message(['tran_id' => 'KBUNKNOWN', 'status' => 'VALID', 'val_id' => 'val-1'])->assertNotFound();
        $message(['tran_id' => ['a', 'b'], 'status' => 'VALID'])->assertNotFound();

        Http::fake(['*' => Http::response('', 500)]);
        $message(['status' => 'VALID', 'val_id' => 'val-1'])->assertStatus(503); // could not be checked: not handled
        $this->assertSame(Payment::STATUS_STARTED, $payment->fresh()->status);

        $message(['status' => 'FAILED'])->assertOk();
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $message(['status' => 'VALID', 'val_id' => 'val-1'])->assertStatus(503);
    }

    public function test_an_unknown_payment_sends_the_browser_to_the_orders_list(): void
    {
        foreach (['success', 'fail', 'cancel'] as $how) {
            $this->post(route('payments.callback.'.$how), ['tran_id' => 'KBUNKNOWN', 'val_id' => 'val-1'])->assertRedirect(route('orders.index'));
        }
    }

    public function test_check_again_finds_a_payment_whose_return_was_lost(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        Http::fake(['*/merchantTransIDvalidationAPI.php*' => Http::response($this->lookup($payment, 'VALID', 'val-1'))]);
        $this->providerSays($payment);

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertSee('Your last payment has no result yet')->assertSee(route('payments.show', $payment));
        $this->get(route('payments.show', $payment))->assertOk()->assertSeeInOrder(['No result yet', 'Check again']);
        $this->post(route('payments.check', $payment))->assertRedirect(route('payments.show', $payment));

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }

    public function test_check_again_finds_the_successful_try_in_a_list(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        Http::fake(['*/merchantTransIDvalidationAPI.php*' => Http::response(['APIConnect' => 'DONE', 'element' => [
            $this->lookup($payment, 'VALID', 'val-1'), $this->lookup($payment, 'FAILED'),
        ]])]);
        $this->providerSays($payment);

        $this->actingAs($order->buyer)->post(route('payments.check', $payment));

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }

    public function test_a_payment_finished_after_check_again_said_failed_still_counts(): void
    {
        // The provider calls a payment FAILED while the buyer is still typing the card number.
        $order = $this->order();
        $payment = $this->attempt($order);
        Http::fake(['*/merchantTransIDvalidationAPI.php*' => Http::response($this->lookup($payment, 'FAILED'))]);
        $this->providerSays($payment);

        $this->actingAs($order->buyer)->post(route('payments.check', $payment));
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->comeBack($payment);

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }

    public function test_check_again_changes_nothing_without_an_answer(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);
        Http::fakeSequence('*')->push($this->lookup($payment, 'NO_TRANSACTION_FOUND'))->push('', 500)->push($this->lookup($payment, 'FAILED'));

        $this->actingAs($order->buyer)->post(route('payments.check', $payment))->assertSessionHas('status', 'SSLCommerz has no result for this payment yet.');
        $this->post(route('payments.check', $payment))->assertSessionHasErrors('payment');
        $this->assertSame(Payment::STATUS_STARTED, $payment->fresh()->status);

        $this->post(route('payments.check', $payment));
        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
    }

    public function test_only_the_buyer_sees_and_checks_a_payment(): void
    {
        $order = $this->order();
        $payment = $this->attempt($order);

        foreach ([$order->seller, $this->buyer()] as $other) {
            $this->actingAs($other)->get(route('payments.show', $payment))->assertNotFound();
            $this->actingAs($other)->post(route('payments.check', $payment))->assertNotFound();
        }
        auth()->logout();
        $this->get(route('payments.show', $payment))->assertRedirect(route('login'));
        Http::assertNothingSent();
    }
}
