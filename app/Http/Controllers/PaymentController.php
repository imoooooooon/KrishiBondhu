<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * F26: paying for an order online (payments.*; SRS "PaymentController"). Rules -> PaymentService, access -> OrderPolicy.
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
}
