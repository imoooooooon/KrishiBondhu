# F4 — Delivery and Cost Calculation

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#96](https://github.com/imoooooooon/KrishiBondhu/issues/96) ·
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
- "Confirm order" appears only when the cost is known. Its form sends only the review token, never an amount.
- The costs are part of the reviewed terms. On confirming they are calculated again while the items are locked; if a
  rate, a district or an accepted delivery type changed, nothing is saved and the buyer sees the new terms.
- Items with no delivery type in common cannot be ordered together; the page says so.
- The order and its `DeliveryArrangement` are saved in one transaction.

### 4.3 After confirming

- The buyer (`orders.show`) and the seller (`farmer.orders.show`, `seller.orders.show`) see the same saved amounts. The
  delivery is named from the reader's side: "The farmer delivers it" for the buyer, "You deliver it" for the farmer.
- The order lists show the total. Orders without a `DeliveryArrangement` show the goods subtotal.
- The platform percentage is not shown on an order, because the order saves amounts, not rates.

## 5. Database

- `delivery_arrangements` (`2026_12_19_100001`): one row per order at most (`order_id` unique), `method`, the two
  districts, the estimated `weight_kg`, the three charges and `total`. CHECK constraints: known methods, no negative
  charge, a total above the charges, and no delivery charge for the two free types.
- `district` (nullable) on `crop_listings` and `agricultural_products` (`2026_12_19_100000`), filled from the area text
  for existing rows. Nullable because old text may name no district; the forms require it.

## 6. Code map

| Layer | Files |
| --- | --- |
| Rates | `config/delivery.php` |
| Business rules | `app/Services/DeliveryCostService.php`, `app/Services/CheckoutService.php` (F5), `app/Services/Districts.php` |
| Model | `app/Models/DeliveryArrangement.php`, `Order::deliveryArrangement()` |
| Controllers | `CheckoutController`, `OrderController`, `ReceivedOrderController` (F5) |
| Views | `resources/views/orders/_costs.blade.php` (the cost list, shared), `checkout/show`, `orders/show`, `orders/index` |
| Tests | `tests/Feature/Delivery/` |

## 7. For F26 (payments)

The amount to pay is `$order->deliveryArrangement->total`. When there is no arrangement (an order from before F4), only
`goods_subtotal` was agreed. Neither may be recalculated.

## 8. Limits and open points

- An order holds the buyer's **district only**, not an address or a phone number. When the farmer, the seller or a courier
  delivers, the two sides must still agree on the exact place, and the order page does not show how to reach the other side.
- The weight of bags, pieces, litres, packets and bottles is an estimate.
- Items in one cart group from different districts use the other-district rate.
- The Bangla texts are drafts for a fluent reader.
