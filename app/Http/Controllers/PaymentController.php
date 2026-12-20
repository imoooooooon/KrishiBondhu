<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * F26: paying for an order online (payments.*; SRS "PaymentController"). Rules -> PaymentService, access -> OrderPolicy.
 *
 * success(), fail(), cancel() and ipn() are called from the provider's site, so they have no session, no signed-in user
 * and no CSRF token (see the routes). They trust nothing they receive and show nothing: the first three send the browser
 * on to show(), which checks the sign-in as usual.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** "Pay online": the form sends no amount. The buyer leaves for the provider's page. */
    public function store(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('viewAsBuyer', $order);

        try {
            return redirect()->away($this->payments->start($request->user(), $order));
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('orders.show', $order));
        }
    }

    /** The result of one attempt, for the order's buyer. */
    public function show(Payment $payment): View
    {
        $order = $payment->order()->with('deliveryArrangement')->firstOrFail();
        Gate::authorize('viewAsBuyer', $order);

        return view('payments.show', ['payment' => $payment, 'order' => $order, 'paymentBlocker' => $this->payments->blocker($order)]);
    }

    /** "Check again": ask the provider about an attempt whose result we do not have. */
    public function check(Payment $payment): RedirectResponse
    {
        Gate::authorize('viewAsBuyer', $payment->order);

        try {
            $checked = $this->payments->recheck($payment);
        } catch (PaymentGatewayException) {
            return redirect()->route('payments.show', $payment)->withErrors(['payment' => __('SSLCommerz could not be reached. Try again in a few minutes.')]);
        }

        return redirect()->route('payments.show', $payment)
            ->with('status', $checked->status === Payment::STATUS_STARTED ? __('SSLCommerz has no result for this payment yet.') : null);
    }

    public function success(Request $request): RedirectResponse
    {
        return $this->backToSite($this->payments->confirm($this->field($request, 'tran_id'), $this->field($request, 'val_id')));
    }

    public function fail(Request $request): RedirectResponse
    {
        return $this->backToSite($this->payments->close($this->field($request, 'tran_id'), Payment::STATUS_FAILED));
    }

    public function cancel(Request $request): RedirectResponse
    {
        return $this->backToSite($this->payments->close($this->field($request, 'tran_id'), Payment::STATUS_CANCELLED));
    }

    /** The provider's own message to our server. It also arrives when the buyer closed the page after paying. */
    public function ipn(Request $request): Response
    {
        $reference = $this->field($request, 'tran_id');
        $closedAs = match ($this->field($request, 'status')) {
            'FAILED' => Payment::STATUS_FAILED,
            'CANCELLED', 'EXPIRED', 'UNATTEMPTED' => Payment::STATUS_CANCELLED,
            default => null, // it says the payment succeeded: that has to be checked
        };
        $payment = $closedAs !== null
            ? $this->payments->close($reference, $closedAs)
            : $this->payments->confirm($reference, $this->field($request, 'val_id'));

        // 503 when a success could not be checked, so the provider does not count the message as handled.
        return response('', match (true) {
            $payment === null => 404,
            $closedAs === null && ! $payment->isSettled() => 503,
            default => 200,
        });
    }

    /** 303: the browser continues with a normal GET, which carries the buyer's sign-in cookie again. */
    private function backToSite(?Payment $payment): RedirectResponse
    {
        return redirect()->to($payment ? route('payments.show', $payment) : route('orders.index'), 303);
    }

    /** One posted value as short text; anything else (an array, a very long text) counts as missing. */
    private function field(Request $request, string $name): string
    {
        $value = $request->input($name);

        return is_string($value) && strlen($value) <= 80 ? trim($value) : '';
    }
}
