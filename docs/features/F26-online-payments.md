# F26 — Online Payment Processing (test environment)

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#113](https://github.com/imoooooooon/KrishiBondhu/issues/113) ·
SRS row: R26 / F26 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F26. Update it in the same PR as any change to F26 behaviour.

## 1. What F26 does

The buyer of an order can pay its confirmed total online. They choose a card, mobile banking or internet banking on the
page of SSLCommerz. An order counts as paid only after our server has checked the payment with SSLCommerz.
**Only the test environment is used. No real money moves.**

| Slice | What | Status |
| --- | --- | --- |
| 1 | The `payments` table, the connection to SSLCommerz, "Pay online" on the buyer's order page | Built |
| 2 | Coming back from SSLCommerz, checking the payment, the result page, "Check again" | Built |
| 3 | Paid or unpaid and the method on both sides' order pages and lists, corrected texts, documentation | Built |

Not F26: real money, refunds, paying the seller out, orders placed before F4.

## 2. Decisions (agreed with Jarif, 2026-12-20)

| # | Decision | Why |
| --- | --- | --- |
| D1 | An order can be paid **after the seller starts processing**, also when completed. | It can no longer be cancelled then (F5), so a cancellation never needs a refund. |
| D2 | The amount is the **saved total of F4**. The browser never sends it. | The buyer pays exactly what they confirmed, and cannot change it. |
| D3 | Coming back to the "success" address **proves nothing**. Our server asks SSLCommerz and compares the reference, the amount and the currency. | Anyone can open that address. |
| D4 | **Every attempt is saved. At most one can be paid**, enforced by the database. | Nothing is lost, and an order is never counted as paid twice. A second payment is marked for a person to look at. |
| D5 | Paying online is **optional** and does not change the order's status. | Paying the seller directly still works. |
| D6 | Only ৳10 to ৳5,00,000 (`config/payments.php`). | SSLCommerz's limits for one payment. |
| D7 | SSLCommerz gets **placeholder buyer details**. | It requires the fields, but a test payment needs nobody's real name, phone or address. |
| D8 | Card and account details are typed **only on SSLCommerz's page**. We store the method (such as Visa), never a number. | Handling card details would be a serious risk. |
| D9 | The test address is **fixed in the code**; no setting turns real payments on. | Real money must not start by mistake. |

## 3. Starting a payment (`PaymentService::start`)

1. Lock the order, check that this is its buyer and that it can be paid (`PaymentService::blocker`).
2. Save the attempt as `started` with a random reference and the total. Release the lock.
3. Ask SSLCommerz for a payment page (`SslCommerzClient::openPaymentPage`) and send the buyer there. The address must be a
   secure page of `sslcommerz.com`.
4. If that fails, the attempt becomes `failed` with a short reason, and the buyer stays on the order page with a message.

The attempt is saved before SSLCommerz is asked, so there is never a payment there that we have no record of.

## 4. Coming back and checking (`PaymentService::confirm`, `settle`)

| Message | What we do |
| --- | --- |
| The browser returns to `payments.callback.success`, or SSLCommerz calls `payments.ipn` | Ask SSLCommerz about the `val_id`, then compare |
| `payments.callback.fail`, `payments.callback.cancel` | Close an attempt that is still open. Nothing becomes paid |
| "Check again" (`payments.check`, the buyer) | Look the attempt up by our reference, then ask and compare as above |

- **Paid** only when SSLCommerz says the payment is valid, for this reference, for exactly this amount, in BDT, and not risky.
- **Review**: the money was taken but the amount, the currency, the risk level or the order is not as expected, or the order was
  already paid. The buyer is told not to pay again, and no new payment can be started for the order.
- When SSLCommerz cannot be reached, or the `val_id` belongs to another payment, the attempt stays as it was.
- A paid or review result is final. The order and the attempt are locked while it is written, so the browser's return and
  SSLCommerz's own message can arrive together and count once.
- The callbacks run **without a session**. The browser sends no sign-in cookie with a form from another site, so starting a
  session there would sign the buyer out. They send the browser on to `payments.show`, which checks the sign-in.

### What the two sides see

- The "Payment" line on the order page of the buyer and the seller: **Paid online** with the method and time, **Payment being
  checked**, or "Not paid online". It never says "unpaid", because the buyer may have paid the seller directly.
- The order lists show a badge for the first two. Only the buyer can open the result page of a payment.
- Completing an order does not need an online payment.

## 5. Setup

Create a free test store at <https://developer.sslcommerz.com/registration/> and put its id and password in your own `.env`
(`SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`). Never commit them. Without a store, the order page does not offer
online payment. Tests never use a real store: `phpunit.xml` empties both values.

## 6. Code map

| Layer | Files |
| --- | --- |
| Rules | `app/Services/PaymentService.php`, `config/payments.php` |
| Provider | `app/Services/SslCommerzClient.php`, `config/services.php` (`sslcommerz`), `app/Exceptions/PaymentGatewayException.php` |
| Model and table | `app/Models/Payment.php`, `Order::payments()`, `Order::settledPayment()`, migration `2026_12_20_200000` |
| Controller, view | `PaymentController`, `resources/views/payments/_pay.blade.php` (on `orders/show`), `payments/show.blade.php`, `orders/_payment.blade.php`, `orders/_payment-badge.blade.php` |
| Tests | `tests/Feature/Payments/` |

## 7. Open points

- Tried with a real test store on 20 Dec 2026, on a developer's computer: one failed and two successful Visa test payments (one
  of them by Jarif), and "Check again" for a successful one. Not tried there yet: cancelling, a risky payment, and mobile or internet banking.
- SSLCommerz's lookup by reference answers `FAILED` for a payment the buyer has not finished, the same as for a refused one. So
  "Check again" can close an attempt too early. If the buyer then finishes paying, the attempt still becomes paid.
- **Paying does not work on the live site yet.** The live server got a test store on 20 Dec 2026, but its connection to
  `sandbox.sslcommerz.com` times out (tried for 20 seconds, from the server and from the app container). The same request from
  a computer in Bangladesh works. The buyer sees "The payment page could not be opened" and the attempt is saved as failed.
- SSLCommerz cannot call `payments.ipn` on a developer's own computer, only on the live site.
- Nobody can clear a "review" payment on the website yet; it is written to the server log.
- The faculty approved SSLCommerz (reported by Jarif on 20 Dec 2026).
- The Bangla texts are drafts for a fluent reader.
