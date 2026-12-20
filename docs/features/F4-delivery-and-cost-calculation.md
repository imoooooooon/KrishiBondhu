# F4 — Delivery and Cost Calculation

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issues: [#96](https://github.com/imoooooooon/KrishiBondhu/issues/96), [#108](https://github.com/imoooooooon/KrishiBondhu/issues/108) ·
Sprint 4 · SRS row: R4 / F4 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F4. Update it in the same PR as any change to F4 behaviour.

## 1. What F4 does

Before confirming an order, the buyer chooses how the goods are delivered and sees the full cost: goods, delivery,
packaging, the platform charge and the total. The order keeps exactly those amounts, and both sides see them.

| Slice | What | Status |
| --- | --- | --- |
| 1 | The rates, the calculation, the table, and a required district for farmers and sellers | Built |
| 2 | The delivery choice and every cost on the review page | Built |
| 3 | The costs on the order pages and lists, corrected texts, documentation | Built |
| 4 | The delivery address at checkout (#108) | Built |
| 5 | Names, phone numbers and the address on the order pages, with notices beforehand (#108) | Built |

Routes: none added or removed. F4 extends F5's `checkout.show`, `checkout.store`, `orders.*`, `farmer.orders.*` and
`seller.orders.*`.

Not F4: taking a payment (F26), booking a courier, tracking a delivery, distance-based charges.

## 2. Decisions (agreed with Jarif, 2026-12-19)

| # | Decision | Why |
| --- | --- | --- |
| D1 | The delivery charge depends on **same district or another district**, and on the weight. Not on road distance. | The buyer can check it by hand, and checkout does not depend on an outside map service. |
| D2 | **Farmers and sellers must choose their district** (one of 64) when they add or edit an item. | The rate depends on it. Free text such as "Shibganj" names no single district. |
| D3 | Old items: the district is read from the area text. When that is not possible it stays empty, the **other-district rate** applies, and the page says so. | Never a cheaper price than the real one, and nothing is guessed silently. |
| D4 | The buyer can choose only a delivery type that **every item in the order accepts**. | One order is one delivery. |
| D5 | **Pickup and buyer-arranged transport cost ৳0** here. Packaging and the platform charge still apply. | The website does not know what the buyer pays their own transporter. |
| D6 | The **amounts are copied into the order**. Changing a rate later never changes a confirmed order. | Both sides must be able to rely on what was confirmed. |
| D7 | Orders from a bulk request (F2) keep their **agreed delivery type**, and the district is read from the agreed area. The buyer chooses it only when the area names none. | F2 already settled the delivery. |
| D8 | Orders placed before F4 stay **goods only**. | Nobody agreed to other charges for them. |
| D9 | When the farmer, the seller or a courier delivers, the buyer must give a **full address** (2026-12-20). | A district is not enough to deliver to. |
| D10 | The buyer and the seller of an order see **each other's name and account phone number** from placing until it is cancelled (2026-12-20). This replaces the rule "no names or phone numbers" of F1, F2, F3 and F25 for placed orders only. | They must agree on the place, the time and, unless the buyer pays online (F26), the payment. |
| D11 | The cart and the review of a cart order show the **seller's name, never the phone number** (requested by Jarif, 2026-12-20). | The buyer must see which items belong to the same seller and are ordered together. |

## 3. Rates ([config/delivery.php](../../config/delivery.php))

Project rates, not those of a real courier.

| Charge | Rate |
| --- | --- |
| Delivery, same district | ৳80 for the first 10 kg, then ৳2 for each kg above that |
| Delivery, another district | ৳150 for the first 10 kg, then ৳5 for each kg above that |
| Third-party delivery (courier) | ৳50 on top of the delivery charge |
| Packaging | ৳1 per kg, for every delivery type |
| Platform charge | 1% of the goods subtotal |

Weight of one unit: kg 1, tonne 1,000, bag 50; piece, litre, packet and bottle 1 each. Only kg and tonne are exact,
so the page says "about … kg".

## 4. Rules

### 4.1 The calculation (`DeliveryCostService::costs()`)

```
delivery  = 0 for pickup or buyer-arranged transport
          = base + (weight − 10, if above 10) × rate per kg + ৳50 if a third party delivers
packaging = weight × ৳1
platform  = goods subtotal × 1%
total     = goods subtotal + delivery + packaging + platform
```

Amounts are exact decimals (`BigDecimal`), never floats. Each charge is rounded to 2 places (half up) first and the
rounded amounts are added, so the total is always the sum of what the page shows.

Example: 50 kg at ৳40, delivered by the farmer from Bogura to Dhaka: 2,000 + (150 + 40 × 5 = 350) + 50 + 20 = **৳2,420**.

### 4.2 The review page (`CheckoutService`, `CheckoutController`)

- The choice is in the address (`delivery`, `district`), so the page can be refreshed. A value the seller does not
  accept, or an unknown district, counts as not chosen.
- "Confirm order" appears only when the cost is known. Its form sends the review token, never an amount.
- When somebody delivers, the form also sends the address: 10 to 200 characters, spaces tidied. It is sent only with the
  confirmation (POST), so it is never in a link. For pickup and the buyer's own transport none is asked for or kept.
- The costs are part of the reviewed terms. On confirming they are calculated again while the items are locked; if a
  rate, a district or an accepted delivery type changed, nothing is saved and the buyer sees the new terms.
- Items with no delivery type in common cannot be ordered together; the page says so.
- When nobody can deliver the order (only pickup or the buyer's own transport is left), the page says so too.
- The order and its `DeliveryArrangement` are saved in one transaction.

### 4.3 After confirming

- The buyer (`orders.show`) and the seller (`farmer.orders.show`, `seller.orders.show`) see the same saved amounts. The
  delivery is named from the reader's side: "The farmer delivers it" for the buyer, "You deliver it" for the farmer.
- The order lists show the total. Orders without a `DeliveryArrangement` show the goods subtotal.
- **Contact box** (`orders/_contact`): the other side's name and phone (tap to call). The seller also sees the address; for
  pickup or the buyer's own transport, the buyer sees the seller's district and is told to ask for the exact place.
- A cancelled order hides the other side's name, phone and address again. The buyer still sees the address they typed.
- Phone numbers and addresses are never shown on listings, offers, requests, the cart, the review or the order lists. Only the
  seller's name is in the cart and the review (D11). Other accounts get 404 as before.
- Checkout and the listing and product forms say beforehand what will be shared.
- An order without an address (placed before #108) says to ask by phone.
- The platform percentage is not shown on an order, because the order saves amounts, not rates.

## 5. Database

- `delivery_arrangements` (`2026_12_19_100001`): one row per order at most (`order_id` unique), `method`, the two
  districts, the estimated `weight_kg`, the three charges and `total`. CHECK constraints: known methods, no negative
  charge, a total above the charges, and no delivery charge for the two free types.
- `district` (nullable) on `crop_listings` and `agricultural_products` (`2026_12_19_100000`), filled from the area text
  for existing rows. Nullable because old text may name no district; the forms require it.

- `delivery_address` (200, nullable) on `delivery_arrangements` (`2026_12_20_100000`): empty for pickup, the buyer's own
  transport and older orders.

## 6. Code map

| Layer | Files |
| --- | --- |
| Rates | `config/delivery.php` |
| Business rules | `app/Services/DeliveryCostService.php`, `app/Services/CheckoutService.php` (F5), `app/Services/Districts.php` |
| Model | `app/Models/DeliveryArrangement.php`, `Order::deliveryArrangement()` |
| Controllers | `CheckoutController`, `OrderController`, `ReceivedOrderController` (F5) |
| Views | `resources/views/orders/_costs.blade.php` (the cost list, shared), `orders/_contact.blade.php`, `checkout/show`, `orders/show`, `orders/index` |
| Tests | `tests/Feature/Delivery/` |

## 7. For F26 (payments)

The amount to pay is `$order->deliveryArrangement->total`. When there is no arrangement (an order from before F4), only
`goods_subtotal` was agreed. Neither may be recalculated.

## 8. Limits and open points

- The phone number is the account's. The buyer cannot give another number for the person receiving the goods.
- The address is free text: it is not checked against the district or a map. There is no map pin and no courier booking.
- A buyer could place an order only to see a phone number. Confirming is limited to 10 per minute and takes stock, and
  cancelling hides the number, but it has been seen.
- The weight of bags, pieces, litres, packets and bottles is an estimate.
- Items in one cart group from different districts use the other-district rate.
- The Bangla texts are drafts for a fluent reader.
