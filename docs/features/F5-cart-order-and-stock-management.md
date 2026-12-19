# F5 — Cart, Order, and Stock Management

**Krishi Bondhu · BRAC University CSE470 · Group 8 · Emon · Sprint 3 · deadline 13 December 2026**

Suggested repository path: `docs/features/F5-cart-order-and-stock-management.md`. Use §22 as the implementation prompt. The approved R5 and R25 requirements are identified in §2. Other choices, including seller-by-seller checkout and the status names, are proposals to reconcile with the current repository. Emon reports F2 and F8 implemented. The F3 specification defines an integration contract; verify its implementation and merge status.

## 1. Demo story and success condition

Karim has 12.500 kg of potatoes available at ৳40/kg. Tania adds 2.500 kg to her cart. Karim still sees 12.500 kg available. Tania reviews the item, seller, unit, price and ৳100.00 goods subtotal, then selects **Confirm order**. She gets a private order number and Karim sees 10.000 kg available. Refreshing the confirmation page or retrying the form leaves one order and the same 10.000 kg.

Tania selects **Cancel order** while the status is **Placed**. Both accounts see a dated cancellation, and stock returns to 12.500 kg. In a second order Karim selects **Start processing** first. Tania can still follow that order, but its cancellation window has closed. Run the same stock demonstration for a farm supply. Finally, show that an accepted crop bid or negotiated supply offer keeps its agreed price at confirmation.

## 2. What the course requires

R5 requires fixed-price crops in a cart, order confirmation, conversion of accepted bulk offers, stock updates that prevent excess orders, visible progress, buyer cancellation before processing and release of reserved stock. The approved feature document also calls for locking agreed terms and notifying users of status changes. R5 explicitly places those updates inside the website. R25 extends fixed-price shopping and the F5 cancellation rule to agricultural supplies. The SRS maps F5 to **Cart, Order, OrderItem, CropListing → CartAndOrderPages → OrderController**.

Use the existing Laravel MVC, Blade, custom CSS/components, optional plain JS and MySQL. Implement the assessed order and stock logic in project code. Preserve the current authentication, multi-role accounts, English/Bangla UI and team workflow. Jarif's sprint plan puts F4 costs and F26 payment after F5. Coordinate their integration points and use existing contracts if either is already present.

## 3. Decisions for Sprint 3

| Question | Proposed behavior | Reason |
| --- | --- | --- |
| When is stock held? | Cart and review are nonbinding. Successful confirmation immediately reduces available-to-sell quantity. | Abandoned carts cannot block other buyers. |
| How many sellers per order? | Keep one buyer cart; group lines by merchant. Confirm one merchant group at a time, as one atomic order. Leave other groups in the cart. | Each seller can process independently. Cancellation, visibility and release have a single owner. |
| Can a buyer change a bulk quantity or combine it with ordinary cart lines? | Review an F2 award or F3 agreement separately and in full. Each accepted source converts to one order at most. | Preserves the exact bargain and avoids accidental repricing. |
| What if stock runs out? | Keep the cart and disclose current availability to the eligible buyer. Require explicit quantity edits and another review. | Silently reducing quantity can make the order unusable. |
| What happens at zero? | Keep the listing and its history. Display **Sold out** and disable new purchases. | Historic orders and cancellations still refer to that stock row. |
| What may be cancelled? | The purchaser can cancel the entire placed order. At processing or later the order has no buyer cancellation action. | Matches the R5 cutoff; partial cancellation and returns would require different stock rules. |
| What does confirmation cost? | Persist the reviewed amounts. Show a goods subtotal explicitly. Only include delivery/fees in a payable total when an authoritative reviewed F4 quote exists. | A future fee must never be silently added to a confirmed price. |

## 4. Product boundaries and source of truth

| Entry | Authoritative source | What F5 owns |
| --- | --- | --- |
| F1 fixed-price crop | Current published crop, farmer, unit, exact list price and available quantity | Cart → review → check live terms → confirm |
| F25 fixed-price supply | Current sellable product, owner, allowed purchasers, native unit, stock, fixed price; read F25 §5 | Same cart and order flow, using the product's actual stock writer |
| F2 selected farmer bid | Actual immutable award of the winning bid, resolved to the buyer, supplying farmer and specific crop lot | Convert the fixed awarded quantity, unit, price and delivery commitments once |
| F3 accepted listing offer | Actual accepted agreement and purchaser-only lookup, for either catalog | Convert immutable agreed terms once. An ordinary repricing alone cannot undo the bargain. |
| F4 delivery and costs | Jarif's future or existing quote and delivery contract | Provide confirmed items and compatible arrangements. Consume a real reviewed quote if available. |
| F26 payments | Verified payment records owned by F26 | Provide authorized order reference, buyer and payable amount when finalized. Fulfillment and payment states remain separate. |

F2 selection and F3 acceptance do not consume stock. A buyer's bid, rejected offer, pending counter or someone else's award cannot be converted. If a producer is missing on staging, complete the independent paths, test F5 against an explicit boundary, and identify that path as pending integration. Do not mark it end-to-end verified or implement another feature's negotiation engine inside F5.

## 5. Actors, privacy and entry points

| Actor | May do | Scope |
| --- | --- | --- |
| Guest | Browse existing public crop and supply pages; sign in to purchase | No private cart or order details |
| Eligible purchaser | Add/edit/remove items, review, confirm, see purchases, cancel eligible orders | Own cart, purchased order or accepted source only; use F1/F25 role policy for each catalog |
| Farmer as crop merchant / F25 product seller | See received orders, open detail, start processing, complete | Only orders where that account is the persisted seller |
| Multi-role account | Switch between **Purchases** and **Sales** using the same account | Never buy own item, process a purchase, or cancel another buyer's order |
| Other signed-in user | No access to private records | Project-standard 404 for another account's resource |

Link **Add to cart** from both item detail pages, **Cart** from the existing authenticated navigation, **My purchases** from the buyer area, and **Orders received** from farmer/seller dashboards. Put **Review order** directly on the F2 winning award and F3 accepted agreement for the purchaser. After conversion that link becomes **View order**, including after cancellation. Never make a buyer locate the original item again to find their order.

**Contact details** (added by F4, 2026-12-20): on the order page the buyer and the seller see each other's name and phone, and the
seller the delivery address, until the order is cancelled. See the [F4 spec](F4-delivery-and-cost-calculation.md), D9 and D10.

## 6. Route and navigation contract

The handoff identifies `cart.items.store` as an existing planned route. It does not give the complete F5 route registry. Start with `php artisan route:list`, `routes/modules/`, F25 §5 and `docs/IA.md` §5. Keep existing route names, verbs, parameters and URLs. The paths below are **fallback proposals** for missing capabilities. Bind either a concrete catalog item or a known source type with an allowlisted resolver.

| Operation | Method and route proposal if missing | Visible result |
| --- | --- | --- |
| View cart | GET /cart | Current buyer's lines grouped by seller |
| Add a catalog item | Existing cart.items.store; keep F25 add route if present | Add once, redirect with “View cart” |
| Edit or remove line | PATCH or DELETE /cart/items/{cartItem} | Set absolute quantity or remove owned line |
| Review fixed group | GET /checkout/sellers/{seller} | Fresh terms for just the current buyer's lines with that seller |
| Review awarded or agreed bulk terms | GET /checkout/awards/{award} or /checkout/agreements/{agreement} | Authorized full-source review; existing order link if converted |
| Confirm reviewed purchase | POST /orders | Validate server-bound review and submission token; redirect to private order detail |
| Find and track orders | GET /orders and GET /orders/{order} | Purchases or sales inbox and a participant-only timeline |
| Cancel | POST /orders/{order}/cancel | Purchaser cancels while placed |
| Update fulfillment | PATCH /orders/{order}/status | Seller takes the next permitted step |

Only a CSRF-protected write may confirm, cancel, edit the cart or start processing. A refresh, email-style link, Back button, filter or pagination link is read-only. Remove “Planned” from working actions and scope JS changes to those buttons.

## 7. Fulfillment states and stock accounting

| From | Action and authorized actor | Next | Change to available stock |
| --- | --- | --- | --- |
| Reviewed | Buyer confirms validated terms | Placed | Subtract each order quantity once |
| Placed | Buyer cancels | Cancelled | Add back each recorded quantity once |
| Placed | Merchant starts processing | Processing | None |
| Processing | Merchant completes fulfillment | Completed | None |
| Completed or Cancelled | View history | Same | None |

Use existing team status names if their semantics match. **Processing starts at the committed seller transition.** Neither viewing the order nor the passage of time closes the cancellation window. If a later sprint needs a shipped state, insert it after processing under the established workflow. Do not infer that an order has been paid from its fulfillment state.

With this model, the catalog quantity is available to sell. A placed line is the record of the held units. Processing consumes the hold economically; available quantity was already reduced at confirmation. No second deduction at processing or completion. A cancelled order remains in history and permanently uses its original F2/F3 conversion reference.

## 8. Screens and field hierarchy

| Screen | Reading order | Recovery or next action |
| --- | --- | --- |
| Catalog detail | Item → unit price → available quantity → quantity field with unit → Add to cart. Bulk action stays visible per F3/F25 contract. | Sold out or hidden item cannot be added. A changed quantity error keeps the person on the item. |
| Cart | Merchant heading → item, unit, editable quantity, current price, line subtotal → merchant subtotal | Update or remove line; review that seller's group. Mark stale/unavailable lines where they sit. Keep other groups usable. |
| Review | Seller → source and item lines → quantity × unit price → delivery commitment if applicable → goods subtotal and any verified charges → cancellation terms | Button says **Confirm order**. Display what is being confirmed, including any costs still requiring a separate decision. |
| Confirmation/detail | Order reference and status → next actor → saved line terms → amounts → available action → chronological status history | Buyer sees cancellation while placed; seller sees **Start processing** and its consequence; both can revisit through their inbox. |
| Purchases / Sales | Status filters, references, counterparty display label allowed by app, goods subtotal, last update | Open order details. Show changed status in the website. Empty purchases link to shopping; empty sales explain where received orders appear. |
| Cancel confirmation | Order ID → items and quantities released → effect on the entire order → confirm or go back | Preserve receipt and cancellation time. “Cancelled” never implies a refund unless verified by F26. |

Use persistent status text and a dated timeline; a transient toast alone cannot satisfy R5. If an in-app notification service already exists, emit its event after commit and deduplicate by order transition. Otherwise the orders inbox and timeline provide persistent in-site updates. No new message broker or email system is needed.

## 9. Stock, quantity and money rules

1. Resolve the native unit, scale, ownership, sellability and remaining quantity server-side. F1's handoff uses kg, tonne or whole pieces, up to three quantity decimals and two price decimals. F25 may use packs or its own unit rules. Validate against its actual model. No implicit kg↔tonne or packet conversion.
2. Confirm positive quantities only. Reject zero, negatives, excess precision, fractional pieces, over-stock, stale content, invisible items and self-purchases. A stock check when adding is useful feedback. The final check belongs inside the confirming transaction.
3. The baseline F1 schema requires `quantity > 0`. A legitimate final-unit purchase must reach zero. Inspect application validators, MySQL CHECKs, model scopes, seller forms, F2 search/bids, F3 eligibility and marketplace queries. If necessary migrate persisted quantity to **≥ 0** while retaining positive initial listing rules. Verify existing sellout/unpublish behavior before enabling a cart. Apply the equivalent check to F25 with Jarif.
4. On every stock write, use the shared lock and bump the catalog version. A seller with an old edit form must get the project's stale response. Label seller quantity as **Available to sell**. Set stock from current locked data; reject changes of unit/stock identity while a cancellable order still references it. Block hard deletion or retain a restockable tombstone and FK. A cancelled hidden/soft-deleted item receives stock back privately; cancellation cannot republish it.
5. Restocking must stay representable even after a manual increase. If the catalog caps quantity at M, enforce **available + quantities still releasable from placed orders ≤ M** for seller replenishment. Calculate under the same item lock or use an equivalent verified existing stock model. At processing those units cease to be releasable. Apply this rule to *all* catalog writers and review DB precision.
6. Store BDT with exact decimals or checked scaled integers. Derive each line subtotal as quantity × unit price, round once to poisha using the shared convention (proposed half-up), then sum rounded line subtotals. Preserve the exact factors. For 2.125 kg × ৳37.25, display ৳79.16. Use wide enough amounts and a documented item-count bound to avoid overflow; derive sizes from actual catalog maxima. Do not use PHP floats for commerce arithmetic.
7. During Sprint 3 with F4 absent, label confirmation **goods subtotal** and explicitly state the delivery/cost scope. Never mark unknown charges as zero, display the amount as a final payable total or retroactively charge the buyer. An F4 quote that later changes a payable amount requires an explicit review/consent flow. Retain F2's agreed delivery terms; no silent change of method, area or dates.

## 10. Accessible bilingual experience

Reuse existing Blade layouts and field, price, alert, badge, button, list and confirmation patterns. On a 360 px screen use one column: item, quantity with unit, price, action. Keep the unit beside every editable amount and use a text label alongside each status color. Avoid per-keystroke cart updates. A normal **Update quantity** submit works with JS off and gives keyboard users predictable focus.

Suggested copy for review: **Cart / কার্ট**, **Confirm order / অর্ডার নিশ্চিত করুন**, **Start processing / প্রক্রিয়াকরণ শুরু করুন**, **Cancel order / অর্ডার বাতিল করুন**, **Goods subtotal / পণ্যের মোট মূল্য**. Before the merchant acts, say “Once processing starts, the buyer can no longer cancel this order.” Link a form-error summary to the affected fields, preserve valid entries and describe the next action. Use the project's BDT formatter, Bangla digits, English/Bangla translations, both themes and Asia/Dhaka display times. Verify no-JS operation, long Bangla names, fractional units and focus after a stale conflict.

## 11. Laravel MVC map

| Component | Main responsibility |
| --- | --- |
| Cart, CartItem | One persistent cart for the signed-in purchaser, typed catalog identity, requested quantities and edit version. |
| Order, OrderItem, order status history | Private buyer/seller identities, lifecycle, immutable item/terms snapshots, accepted source reference, chronological transitions. |
| CartController / OrderController + Form Requests | Render screens, authorize scope, validate input shape, delegate changes, redirect after writes. Fit existing routes and naming. |
| Cart and order policies | Check purchaser, seller, catalog eligibility and action scope. Prevent access across users through nested route bindings. |
| Checkout/order service | Resolve reviewed lines or accepted source, compare terms under lock, create order and lines, reserve/release stock, enforce valid transitions. |
| Catalog models/services | Expose available quantity, unit, version and locked stock updates using each catalog's actual conventions. Reuse F1/F25 writers. |
| Blade views | Render structured rows, agreement or award terms, totals, status and next action. Price decisions, authorization and DB queries stay server-side outside views. |

A small shared checkout service with explicit crop/product lookups is sufficient for the course project. Keep order-facing methods readable: review a merchant group or bulk source, confirm, cancel, start processing, complete.

## 12. MySQL design and safe migration

Use the actual parent-key types. Proposed relations and indexes follow the operations the app must execute.

| Table | Fields and guarantees |
| --- | --- |
| carts | PK, buyer_id unique FK users, version, timestamps. One persistent cart per purchaser; safely create on first write. |
| cart_items | PK, cart_id, exactly one of crop_listing_id / agricultural_product_id, quantity, timestamps. Unique (cart_id, crop_listing_id) and (cart_id, agricultural_product_id); enforce exclusive item FK. A single account cannot create duplicate lines for the same typed item. |
| orders | PK and existing public reference convention, buyer_id, seller_id, source kind (fixed/F2/F3), nullable source FKs if installed, state, version, BDT, goods_subtotal, buyer-scoped unique confirmation UUID, immutable normalized request fingerprint, timestamps. Parties differ. Unique F2 award FK and unique F3 agreement FK independently. Fixed orders have neither. |
| order_items | order_id FK, one inventory identity per line, item name, quantity, unit, confirmed unit price and line subtotal. Preserve F2 source delivery method, area and dates at the appropriate order/line level. Snapshot any other displayed binding terms. Stock restoration uses typed identity and quantity. |
| order_status_events | order_id, monotonically increasing sequence, state, actor_id, UTC time. Unique (order_id, sequence). Opening event, transition and stock effects commit together. |

Add buyer- and seller-led indexes on orders for `updated_at, id` pagination; index reverse lookup from a referenced inventory item to order lines for pending holds. Prefer exact FK-backed source identity. F2's proposed award key is the bulk request ID; inspect its actual implementation. If F3 is not merged, ship the independent core migration and add the F3 FK/check in a follow-up migration after its table exists. Never add a FK to a guessed table. Record integration status honestly.

Size quantity, money and totals for both catalogs. In F1 alone, a maximum unit price times maximum quantity can reach ৳1 trillion. A field sized like the unit-price column cannot hold that line subtotal. Validate multiplied and accumulated limits at the API and DB boundaries. Use UTC timestamps and existing restrictive deletion or safe archival conventions. Run forward migration on an isolated database with legacy stock/listings. Existing sellers, prices, photos, open bids and agreements retain their data. Confirm old positive-stock constraints have really been superseded. Never truncate development data to make a migration pass.

## 13. Confirmation, cancellation and concurrency

**Cart writes.** Lock the buyer's cart row before changing lines. Add once per form using the repo's submission-token pattern or an equivalent persisted idempotent absolute-quantity command with version checking. Separate intentional adds may increase quantity. PATCH sets an absolute quantity; removing a line touches no stock. Increment cart version on a material change. Another buyer's line is never accessible by supplying its ID.

**Review.** Build a buyer-bound review from server data. Bind the exact merchant, source kind/ID or cart group, item identities, quantities, units, prices, delivery commitments, authoritative fee quote if any, and an opaque unique confirmation token. Use the project's server-side session review keyed by token or a signed tamper-evident payload; support two tabs independently. Give the review a documented short validity window, e.g. 15 minutes, which holds no stock. A changed cart version may conservatively require re-review. An already committed retry can still recover the existing order after the review expires or the cart clears.

**Confirm in one DB transaction.**

1. Authenticate. For the same buyer and token, return an existing order only for the same original request. A different payload using the token is a conflict. Authorize the source and buyer role before disclosing private terms. A retry of a legitimately converted bulk source returns the same private order even when a new review token is used or that order was cancelled.
2. Serialize a fixed checkout against cart edits by locking its cart and reloading the selected group. Lock the catalog rows in one documented total order, e.g. crop before supply, then numeric ID ascending. Use current rows under lock, including for stock and seller identity. For immutable F2/F3 awards use their authoritative participant-scoped reads and the order source uniqueness guarantee. Where a source itself must be locked, follow the producer's real lock order across services (F3 uses item before negotiation). Never introduce a reverse lock dependency.
3. Resolve authoritative terms by source. Fixed lines use current displayed catalog price and quantity. Recompare against the review and require a fresh confirmation after a changed price, item/unit, seller, binding delivery/fees or cart content. A mere stock/version change can proceed if the reviewed terms still match and enough stock remains. F2/F3 use the saved deal price and exact quantity regardless of ordinary catalog repricing. Verify sellability, identity/unit, source owner, stock and applicable delivery commitments; an F2 needed-by date that can no longer be fulfilled needs a fresh arrangement, not a silent substitution. Define the accepted date boundary in Dhaka time.
4. Aggregate required quantity per **typed inventory ID** and verify sufficiency for all lines before any effective commit. Write the order, fixed snapshots and **Placed** event. Decrement each stock row with its lock, enforce nonnegative availability, and bump its version once. Delete only the purchased cart group's lines and increment cart version. Bulk checkout does not clear unrelated cart lines.
5. Commit everything or nothing, then redirect. On a uniqueness race, roll back and look up the winning record in a fresh transaction/current read; return it only if it is the same authorized operation/source. Check for a winning replay before surfacing “stock unavailable” or “cart empty” when requests overlap. Keep the transaction short; run external calls and notifications outside it. Use bounded deadlock retries according to the repo's DB convention and reuse the same token.

**Cancel or process.** Authorize against the persisted purchaser or seller. Both operations must serialize on the same order before deciding its transition. For cancellation, read immutable line IDs, lock affected catalog rows in the same global order used by checkout, then lock/reload the order. For processing/completion an order-row lock suffices if no catalog lock is subsequently acquired. Require expected version, current state and actual actor. In a cancellation transaction move **Placed → Cancelled**, restore exact quantities to their original rows (including archived/soft-deleted rows as applicable), bump stock versions, append one event and increment order version. A repeat of the already committed same action returns its current outcome without appending another event or moving stock. If processing won, cancellation receives a conflict. If cancellation won, processing receives a conflict. Never recreate inventory under a new owner or auto-unhide a listing.

**Invariant for the viva.** With no manual inventory changes, 12.500 kg starting stock less confirmed orders plus released cancellations equals the current available quantity. Processing and completion contribute zero additional deductions. The order/event history and the locked catalog balance must agree after a failure, retry or race.

## 14. Query design and observability

Paginate purchases by buyer and sales by seller with a stable timestamp + ID tie-breaker; use the project's page size (handoff: 12). Filter in SQL before pagination. The list shows snapshot summaries without loading every line, event, item photo or private profile. A detail GET loads the scoped order, snapshot lines and dated status events in bounded queries. The cart can group its lines by seller after batch-loading each catalog type. Apply the project cart-size limit, or set a modest explicit bound after checking the largest supported checkout and total precision.

Capture query counts for one and twelve orders, then inspect EXPLAIN for buyer list, seller list and item hold lookup on representative MySQL data. Record dataset size and observed counts. Use operational logging for order reference, transition and outcome only as appropriate; avoid addresses, commercial floors, raw session or submission tokens.

## 15. Security and teammate contracts

Derive buyer from the session and seller from the item/accepted source. Use explicit allowed inputs, participant policies, scoped bindings, CSRF, write throttles and escaped server-rendered output. A hidden field, signed URL or ULID alone confers no permissions. Never trust submitted stock, price, fee, order state, seller ID or line subtotal. An unrelated user receives the app's private-resource response without the real order number, counterparty, address or timeline. Keep buyer purchases and merchant sales separately scoped even with multiple roles.

**For F4:** expose an authorized review of typed item lines, quantity, currency, confirmed price source, available delivery modes and any negotiated arrangements. If a live F4 quote exists, bind its identifier/revision and amounts to the review and confirmation; reject stale or incompatible quotes. With F4 absent, store the goods-only scope explicitly. Jarif should be able to extend a cost breakdown without rewriting item history.

**For F26:** provide a stable order reference and authorized immutable amount/currency only when there is a finalized payable total. Keep payment attempts, success/failure verification, refunds and payment-provider callbacks in F26. If existing F26 code already allows paid pre-processing orders, coordinate cancellation with its real reversal/refund contract and surface the true payment/refund state. Fulfillment cancellation and external settlement are distinct. A future callback cannot put a cancelled order into processing.

## 16. Failure and recovery

| Situation | Buyer or merchant feedback | Database outcome |
| --- | --- | --- |
| One line in a seller group is short | Identify item, requested amount and currently available amount; return to the editable cart | No order for that group, no quantity deducted, cart retained |
| Price or binding terms changed since review | Show old and current terms safely; require explicit re-review | No purchase at an unseen price |
| Someone else bought the last unit | “Sold out” with return to cart or source receipt | No negative quantity or second reservation |
| Confirmation response lost | **My purchases** shows the order; same-token retry recovers it | One reference, one set of lines and one stock movement |
| Accepted source already converted | Link the purchasing account to its existing order, including cancellation status | Source consumed once |
| Buyer cancels while seller processes | Losing action sees current status and timestamp with reload | Exactly one valid transition; stock follows the winner |
| Seller hides the item before cancellation | Private order remains readable and can still be cancelled while placed | Stock restored to its original row; public visibility unchanged |
| Failure after changing the first of several rows | Normal retry/reload feedback | Rollback includes order, events, all stock changes, source claim and cart removal |

## 17. Acceptance and regression matrix

Use the designated MySQL test database, HTTP entry points and independent committed fixtures for concurrent tests. Assert persisted quantities, versions, snapshots, source links and event counts alongside the page outcome.

| ID | Exercise | Expected evidence |
| --- | --- | --- |
| T01 | Add a crop, update to 2.500 kg, remove it; replay an add and PATCH from a stale tab. | Owned persistent cart; one intended add; edit conflict handled; stock unchanged. |
| T02 | Add a supply using its eligible farmer purchaser; try fractional whole packs, quantity zero, negative or excess decimals. | Correct unit validation and F25 role policy; no invalid lines. |
| T03 | One multi-role purchaser adds items from two sellers. Confirm one group. | Exactly one seller on the order; other group's cart rows survive and other merchant cannot see this sale. |
| T04 | Two lines for one seller, one becomes unavailable. Then confirm after correcting the cart. | First attempt rolls back all lines; second creates exactly the reviewed group. |
| T05 | Fixed item repriced after review; seller changes unit, or buyer edits the cart in another tab. | Fresh review required for materially changed terms; buyer never silently buys the wrong quantity or price. |
| T06 | Confirm 2.500 kg from 12.500; also buy exact remaining stock; repeat on F25. | Correct version increments, zero persists legally, sold-out UI; new order blocked until restock. |
| T07 | Select an F2 award, convert after a list-price edit, and test an ineligible lot or unfulfillable delivery. | Only awarded buyer and winning lot; saved price, quantity and binding delivery terms survive; invalid conversion changes no stock. |
| T08 | Convert an F3 crop agreement and supply agreement; try pending/rejected, another buyer's source and same numeric ID of the other source type. | Only authorized accepted typed sources convert; actual agreed prices preserved. |
| T09 | Replay confirm with same token, then reuse it with changed terms. Retry a converted bulk source with a fresh token, including after cancellation. | One order/source and one deduction; mismatched token rejected; cancelled order remains linked. |
| T10 | Two buyers concurrently confirm the last units; separately submit two concurrent conversions of one award/agreement. | One winning quantity or source, no duplicate order, no negative stock. Verify final rows using fresh reads. |
| T11 | Buyer cancels a placed multi-line order twice, including a sold-out line and a hidden line. | Each quantity and version restored/advanced once. Visibility preserved. One cancellation event. |
| T12 | Merchant starts processing, then completes. Attempt cancellation, skipped transitions or repeated completion. | Valid timeline visible to both parties; no post-processing cancellation or further stock deduction. |
| T13 | On two independent connections race cancellation against start-processing. | Exactly one wins; final state, release quantity and timeline agree. Test both possible winning orders. |
| T14 | Merchant uses old editor after checkout; merchant changes quantity near the catalog cap or attempts unit change/deletion while units can be released. | No stale overwrite, unrecoverable quantity, lost identity or failed later restock. |
| T15 | Inject a failure after first decrement or during multi-line restoration on isolated DB. | All order, line, event, source, cart and stock changes roll back together. |
| T16 | Try unrelated cart line/order/source IDs, cross-seller processing, buying one's own listing, forged price/role or missing CSRF. | No private data or mutation; HTTP status follows project policy. |
| T17 | Calculate 2.125 × ৳37.25, multiple fractional lines, max legal quantity/price, excess scale, and sweep price/fee changes between review and confirm. | Correct per-line round/sum, no float drift or overflow, no unreviewed total. |
| T18 | Submit with disabled JS; test Bangla/English, mobile, keyboard, empty cart, sold out, stale, and processing cutoff. | All essential actions usable; translated status updates persist in-site after reload. |
| T19 | Migrate existing items containing positive stock; use authenticated crop marketplace and F25 shop, F2 search/winner receipt and F3 agreed receipt. | Existing history retained; entry points work and private floors stay private. Run the project regression suite. |
| T20 | Run full order lists, ask for an out-of-range page, rerun local demo seeding after a real cancellation. | Stable scoped pagination, bounded queries; demo rerun preserves manual order states and quantities. |

Sequential checks alone cannot verify contention. For T10 and T13 use two connections against the same committed fixture, synchronize overlapping operations and inspect final state. A unit test of a mocked F3 producer is useful contract coverage; label an actual F3→F5 browser/HTTP test separately.

## 18. Human review and viva questions

Give one teammate the buyer login and another the merchant login. Ask the buyer to explain aloud what they are confirming, how much remains available and until when they can cancel. Ask the merchant to locate the incoming order through navigation and explain the effect of **Start processing**. Repeat with a negotiated order after its listing price has changed. Record confusion around unit price, subtotal, payment and delivery scope.

Questions Emon should be ready to demonstrate:

- Where does a cart line become a binding order? Which check prevents both buyers from taking the last unit?
- Why is an order's agreed price still correct tomorrow, even if the catalog price changes today?
- Why can a zero-stock listing exist? Where does cancellation put its last unit if the seller has hidden the listing?
- How do a buyer's **Cancel** and a seller's **Start processing** avoid contradictory outcomes?
- How do the F2 and F3 source keys, the confirmation token and the order version each prevent a different class of duplicate or stale action?

## 19. Local demo data and credentials

Use the existing local-only demo mechanism and cached photos. The handoff lists **Tania Rahman** (buyer, 01700000006), **Karim Mia** (farmer, 01700000001), **Nasrin Akter** (farmer + buyer, 01700000005) and **Salma Khatun** (farmer/worker, 01700000002), with local demo password `password`. Find the actual F25 seller identity in `docs/demo-assets.md`; verify current logins. Tania buys Karim's crop, Nasrin buys a farm supply, and Salma tests unrelated access.

| Fixture | Local setup and purpose |
| --- | --- |
| Fixed crop | Dedicated 12.500 kg lot at ৳40/kg belonging to Karim. Record its public detail URL. |
| Farm supply | Use an eligible F25 product with a real seller, defined unit, price and enough stock. Include one exact-final-unit case. |
| Buyer with multi-seller cart | Two items from different merchants for a purchaser authorized in both relevant catalogs. Use two crops if easier. |
| Bulk sources | One real F2 awarded request with enough inventory and one real F3 accepted agreement if integrated. Seed through existing feature contracts; save their real IDs and expected quantities/prices. |
| Placed / Processing examples | Prefer creating them through actual confirmed commands. If seeded, reuse F5 transactions so balances reconcile. Keep a fresh fixture for the live demo. |

Seed by stable fixture IDs in local development only. Reruns must not restore the original stock, duplicate orders, re-award sources or overwrite a student's manual cancellation. Use separate fixtures for competing tests; never require wiping the development database to demonstrate a second case.

## 20. How Emon tests it

1. Verify the local DB target, run pending migrations with `php artisan migrate`, then the repo's documented local demo setup (handoff baseline: `php artisan db:seed --class=DemoSeeder`). Use a normal and a private browser window for separate accounts.
2. As Tania, use F2 search to open Karim's demo crop, add 2.500 kg, open **Cart** and review Karim's group. As Karim, verify 12.500 kg still available. Confirm as Tania. Record order reference, ৳100.00 goods subtotal and 10.000 kg remaining.
3. Cancel that order before processing. Reload both windows. The order remains in history and stock is 12.500 kg. Place a second order. As Karim choose **Orders received → Start processing**. In Tania's already-open tab try cancellation; it must resolve to the current processing status. Completing the order should leave stock unchanged.
4. As Nasrin, add a real farm supply and confirm. Verify supplier access and native units. As Salma, open a copied private order URL and verify no details appear.
5. Open a selected F2 award as the winning purchaser, review its exact terms and convert. Repeat from an F3 accepted agreement if available. Click the source again and confirm it opens the same order. Compare agreed unit price to the listing after a normal repricing.
6. Rehearse a stock conflict on an isolated demo fixture, then repeat one order in Bangla at phone width with JS disabled. Record actual screen paths, URLs, demo item IDs, before/after balances and checks that remain pending.

## 21. Delivery sequence and shared files

1. Read the current workflow and locate the Sprint 3 F5 issue. Use Emon's `emon/` branch convention from appropriate staging. Check actual F3 state/branch before depending on it. Preserve F2, F8, F3 and teammates' work.
2. Inventory routes, F1 and F25 quantity constraints, validators, publication scopes, stock edit/version paths, F2 awards and F3 accepted offers. Resolve actual payment/delivery dependencies. Coordinate Jarif-owned shared files including the F25 product model/shop and F4/F26 contracts.
3. Migrate safely for zero stock, cart, orders, lines, source uniqueness and events. Build one vertical fixed crop flow including cancellation; prove it under contention. Extend to F25, the seller inbox and both bulk conversions. Run regressions on catalog edits, photos, search and negotiation availability.
4. Wire the navigation, source links, bilingual screens and seeded walkthrough. Run focused MySQL tests, `composer check`, concurrency cases, manual UI checks and query measurements. Report exact outcomes and limitations.
5. Update `docs/IA.md` §5 and change log, `docs/srs.md` R5 status and revision, `docs/demo-assets.md`, `docs/ai-usage.md`, and relevant architecture/F1/F2/F3/F25 handoffs. Notify teammates per repo workflow of pending migrations after pulling staging. Prepare the PR for staging; follow student confirmation before an agent-performed merge.

## 22. Copy-ready prompt for Claude Code

Place this spec at `docs/features/F5-cart-order-and-stock-management.md` and use the following prompt.

~~~text
I am Emon (branch prefix emon/). Implement my Sprint 3 F5/R5 Cart, Order, and Stock Management for Krishi Bondhu using docs/features/F5-cart-order-and-stock-management.md. F2 and F8 are implemented. Check the actual F3 checkout/merge state. Support F1 crops, F25 supplies, selected F2 bids and accepted F3 offers through their real contracts.

Read AGENTS.md, CONTRIBUTING.md, docs/workflow.md, docs/project-context.md, docs/architecture.md, docs/design-system.md, docs/IA.md, docs/srs.md, setup/third-party/AI-usage docs, docs/demo-assets.md, the F1/F2/F3 specs and their implementation records, and docs/features/F25-agricultural-product-sales.md §5. Inspect lockfiles, live route definitions/middleware, models, catalog writers, positive-stock constraints, validators, owner/version conventions, seeders, migrations and tests. Inspect the worktree and use the team issue/branch workflow. Preserve unmerged and teammate changes. Coordinate shared files and F25/F4/F26 contracts through the team's normal process.

Before editing give me a short map of actual routes, inventory fields and zero-stock migration, seller and purchaser rules for each catalog, the F2/F3 source shapes actually present, F4/F26 availability, locks, and shared files. Continue with routine decisions. Resolve independently deliverable work if a producer is absent. Mark the real missing integration explicitly. Keep Laravel MVC, Blade, MySQL and existing UI components. Implement assessed stock rules in project code.

Build the authenticated persistent cart, seller-group checkout, full accepted-source conversion, private buyer and seller order views, immutable line snapshots and in-site status history. Reuse planned routes. Let carts hold no stock. Confirm with reviewed server-bound terms, exact decimals, a transaction, consistent row locks, unique confirmation tokens and unique source claims. Maintain one source of available stock and allow a legitimate final-unit purchase. Prevent over-ordering, stale merchant stock overwrites and unit changes that would break restoration. Changed fixed prices require re-review. Accepted bulk prices survive ordinary repricing; item, unit, seller and availability must remain valid. Keep F2 delivery commitments. A committed cancellation preserves its order and original source.

Implement Placed → Processing → Completed and buyer cancellation only from Placed, mapped to existing confirmed team states if needed. On cancellation, restore the exact order quantities once without republishing hidden items. Competing cancellation and processing must serialize. Processing/completion never debit inventory twice. Ensure order state, lines, events, stock and cart cleanup commit or roll back together. Show goods subtotal and use F4/F26 only through real reviewed cost and payment contracts. No invented free delivery, payable total, paid status or refund.

Create idempotent local demo fixtures, verified accounts and actual URLs for a normal crop purchase, farm-supply purchase, a cancellation, a processing cutoff and each available bulk path. Reuse existing photos. Verify English/Bangla, mobile, keyboard and no-JS flows in the app. Test §17 on the designated MySQL test database, especially last-stock races, accept-source retries, cancel vs process, zero stock, foreign order access and rollback. Run composer check and relevant regressions. Record actual browser, concurrency, performance and integration outcomes. Do not claim an unexecuted test passed.

Do an independent final diff review. Update living docs, AI disclosure and §24. Finish with a Start here walkthrough, actual routes, migrations and seed commands, demo logins and item/order IDs, stock before/after, tests and gaps, important viva explanations and a PR description for staging. Follow repo rules for student merge confirmation. No deployment, force-push or destructive development DB reset.
~~~

## 23. Sources

- Group 8 approved feature document, *Order & Stock Management*; Group 8 SRS §4 R2, R3, R4, R5, R25 and R26. R5 supplies the cancellation cutoff and in-site updates. R25 adopts F5's cancellation rule.
- *Krishi Bondhu: remaining features, Sprints 2–4*, pp. 1–2; Emon's December staging handoff, `context(1).md`, §§4–5 and 7. These establish ownership, existing stock constraints, known demo accounts and the F25 coordination point.
- F2 feature specification §§12–13 and its implementation record; F3 specification §§13 and 15 and its implementation record when available; Jarif's repository F25 specification §5. The current implementation governs actual route and column names.
- Transaction behavior and exact money columns. [MySQL locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html) · [MySQL fixed-point types](https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html)
- Participant and owner authorization patterns. [Laravel authorization](https://laravel.com/docs/13.x/authorization)

## 24. Implementation record

**Status: implemented on branch `emon/f5-cart-and-orders` (issue #55), 2026-12-05, built with Claude Code at Emon's
request (see [ai-usage.md](../ai-usage.md)). Merged into `staging` in PR #56.** F3 (PR #54) was merged into `staging` first, at
Emon's choice, so F5 branches from a staging that has F2, F3 and F8. Every flow below ran end to end (tests and a
signed-in smoke run, §24.6). Not yet checked in a real browser: §24.7.

### 24.1 What was found before building

- **Routes** (all existed on `PlannedController`, URIs and names kept, none added): `cart.show`, `cart.items.store`,
  `cart.items.update` / `destroy` (`{item}` = a cart line), `checkout.show`, `checkout.store`, `orders.index`,
  `orders.show`, `orders.cancel`, `farmer.orders.index/show/status`, `seller.orders.index/show/status`. The §6 fallback
  paths were not needed: the review is `checkout.show` with `?seller={id}&catalog=crop|supply`, `?award={bulk request
  id}` or `?agreement={negotiation id}`, and confirming is `checkout.store`. IA lists `checkout.*` as F4 ("delivery choice
  and full cost review"): F5 builds the goods part of that page and F4 will add delivery and costs to it (Jarif to agree).
- **Stock:** F1 `crop_listings.quantity` (DECIMAL(12,3), CHECK `> 0`) and F25 `agricultural_products.stock_quantity`
  (CHECK `>= 0`) stay the one source of available stock. The F1 CHECK became `>= 0`.
- **Who buys:** any signed-in account (IA §2), on both catalogs, except its own items (403). Crop orders are received in
  the farmer area (Farmer role), farm-supply orders in the seller area (Seller role); other roles 403, other sellers 404.
- **Sources:** F2 `bulk_request_awards` (key `bulk_request_id`; buyer = the request's buyer, seller = the bid's farmer,
  lot = the bid's listing); F3 `price_offers` with status `agreed`, read through `NegotiationService::acceptedForOrder`.
- **F4, F26:** not built when F5 was (F4 was added later, see §24.7). Only the goods subtotal is shown; no delivery fee, payable total, payment or refund state.

### 24.2 Schema (migration `2026_12_05_100000_create_cart_and_order_tables`)

- `crop_listings_quantity_check` → `quantity >= 0 AND quantity <= 1000000` (forms still require > 0 for a NEW listing).
- `carts` (one per account, `version`), `cart_items` (exactly one of crop/product, unique per cart and item, `add_token`).
- `orders`: buyer, seller, `catalog` (crop|supply), `source` (cart|bulk_award|price_offer) with unique nullable
  `bulk_request_award_id` (FK to the award) and `price_offer_id`, `status`, `goods_subtotal` DECIMAL(16,2), copied F2
  delivery terms, `version`, unique `(buyer_id, confirmation_token)`, `fingerprint` (sha256 of the reviewed terms),
  `placed_at` / `processing_at` / `completed_at` / `cancelled_at`. CHECKs: parties differ, source columns match the
  source, timestamps match the status, subtotal > 0. Indexes `(buyer_id, updated_at, id)`, `(seller_id, catalog, updated_at, id)`.
- `order_items` (copied name, unit, quantity, unit price, line subtotal DECIMAL(16,2); one item per line) and
  `order_status_events` (unique `(order_id, sequence)`). Money size: 1,000,000 × ৳1,000,000 per line, ≤ 20 lines per cart.
- All order foreign keys restrict deletion; cart lines cascade (they are not history). Ran, rolled back, ran again.

### 24.3 Rules as built

- **Choosing items** (added 2026-12-20, Jarif): the cart groups lines under the seller's name, with a tick box per line and
  "Select all" per seller (`public/js/cart.js`). `checkout.show` takes the ticked lines as `items[]`; without it, the whole group.
  Lines of another seller or cart are ignored. Only the ticked lines are ordered and leave the cart. A sold-out or hidden
  line cannot be ticked and no longer blocks the others.
- **Cart icon** (added 2026-12-20, Jarif): for a signed-in account the header icon (`cart/_icon`, also on phones) shows how many
  different items are in the cart, and shows a small window with the newest 4 and their photos while the
  cursor is on it, or after one tap on a phone; a mouse click goes to the cart (`cart.show?preview=1`,
  `public/js/cart-preview.js`). Without JavaScript it is a link. A hidden item shows an icon: its photo is private.
- **Cart** (`CartService`): holds no stock; locks the cart row on every write; an add form's token adds once; PATCH sets
  an absolute quantity and, like DELETE, must send the cart version (a change from another tab is refused).
  Whole units for counted items; more than the stock or a hidden item is refused as early feedback only.
- **Review** (`CheckoutService::review*`): built from server data, stored in the session under its own token (two tabs
  = two reviews), valid 15 minutes, holds no stock. Cart prices are today's prices; F2/F3 use their saved price and
  quantity even after repricing. Problems (hidden, other unit, not enough stock, F2 delivery no longer offered or
  needed-by date passed, a line under one poisha) are listed and there is no Confirm button.
- **Confirm** (`CheckoutService::confirm`, one transaction): same token = the same order (fingerprint must match);
  a converted F2/F3 source = its existing order. Lock the cart, then the items (crops before products, each by id),
  re-check everything on the locked rows (and, for cart orders, the reviewed lines still in the cart with the same quantities and prices),
  write the order, lines and "placed" event, subtract each quantity and add 1 to the item's version, remove the bought
  cart lines. Any difference → no order, nothing changed, back to a fresh review that names what changed.
- **Cancel** (buyer, only while placed): item rows (same order), then the order row; each line's exact quantity goes
  back to its own row, even if hidden or removed (never republished). **Start processing / complete** (seller): the order
  row only; no stock change. A repeat of a finished action returns the current order; the losing side of a race gets 409.
- **Owner edits** (F1 and F25 services, under their own row lock): while placed orders could still give stock back,
  the unit cannot change and stock + that amount ≤ 1,000,000. An owner's form opened before an order is refused (409)
  because every stock change adds 1 to the item version.
- **Money:** line = quantity × unit price, rounded once to the poisha (half up); total = sum of rounded lines.
  2.125 kg × ৳37.25 = ৳79.16 (tested). Exact decimals (brick/math), never floats.

### 24.4 Deviations from this specification

- No separate award/agreement review routes: `checkout.show` takes `award` / `agreement` (no route added).
- One order per seller **and catalog**: an account that sells both crops and supplies gets two orders, one in each area,
  so each lands in the right inbox (farmer.orders vs seller.orders).
- Cancelled F2/F3 sources stay linked to their cancelled order and cannot be ordered again (spec §7 "permanently").
- In-site updates are the order pages, lists and dashboard counts ("Orders received (N new)"); no notification service.
- Guests see "Sign in to buy"; after signing in they land on the dashboard (no return address for a POST form).

### 24.5 Demo data (local only)

`OrderDemoSeeder` (in `DemoSeeder`): Karim's "Potato — Diamant (12.5 kg lot)" for the live walkthrough, Salma's tomato
lot with placed, processing and cancelled orders from Tania, Mitu's gypsum (5 bags, 1 sold, a completed order to
Nasrin). Details: [demo-assets.md](../demo-assets.md#f5-demo-orders). On this computer's dev database: potato
`/marketplace/crops/21`, gypsum `/shop/products/11`. Ran twice: nothing added the second time.

### 24.6 Evidence (what actually ran)

- **Feature tests** on `krishibondhu_test` (`tests/Feature/Orders/`, 34 tests): T01, T02 (cart and units), T03 (one
  order per seller group), T04 (one short line stops the group), T05 (repricing and edited cart need a new review), T06
  (last units → 0 and sold out, both catalogs), T07/T08 (F2 award and F3 agreements for both catalogs, ineligible and
  foreign sources), T09 (token and source retries, after cancellation too), T11 (cancel restores once, hidden and sold
  out lines), T12 (processing cutoff, no skipped steps), T14 (stale owner form, unit change, stock cap), T15 (crash after
  the stock moved, in confirm and cancel: nothing left behind), T16 (strangers, wrong area, roles), T17 (rounding, the
  largest line), T20 (lists, filters, pagination, equal query count for 1 and 14 orders) and the demo seeder.
  Five existing tests that expected the placeholder cart or "Ordering is coming in F5" were updated.
- **Two-connection race tests** (real row locks, committed data): two buyers for the last units (one order, 4 kg left,
  never negative); two tabs converting one F3 agreement (one order, one deduction); processing vs cancellation with
  each side winning once. In each, the app's write waited for the lock, re-checked and was refused or returned the winner.
- **`composer check`**: passed, 659 tests.
- **Signed-in smoke run** (no JavaScript, dev server, `curl`, four sessions): Tania added 2.5 kg (stock still 12.500),
  the review showed ৳100.00, confirm → Order #5 and 10.000 kg, the same confirm again → the same order and 10.000 kg;
  Salma got 404 on that order; Karim saw "Start processing"; Tania cancelled → 12.500 kg. Second order: Karim started
  processing, Tania's open tab got 409 "started processing…", Karim completed it, stock 11.500 (no second deduction).
  Nasrin bought the last 4 gypsum bags (0, "out of stock"). Nasrin's F3 agreement converted at ৳7,600 and then showed
  "Ordered as Order #8". The Bangla order page showed অর্ডার #৫ and the cancellation event.
- **Query counts and EXPLAIN** (dev data, 8 orders): the purchases list makes 3 queries for any page size (count, page,
  item names). Buyer list uses `orders_buyer_list_index`, seller list `orders_seller_list_index` (both ref, backward
  index scan). The "stock held by placed orders" lookup scanned the 8-row `orders` table here; the FK index on
  `order_items.crop_listing_id` is available when the table grows.

### 24.7 Not done or still open

- **No real-browser check yet:** 360 px, light/dark, keyboard focus and a screen reader were not checked in this session.
- Bangla strings (133 new) are drafts for a fluent reader.
- Jarif to be told: F5 uses F4's `checkout.*` routes for the goods review, and changes F25 files
  (`AgriculturalProductService` calls the order stock guard, `ShopController`, `shop/show`, `ShopBrowseTest`).
- **Done by F4** (2026-12-19, [F4 spec](F4-delivery-and-cost-calculation.md)): delivery choice and costs on `checkout.show`,
  saved with the order in `delivery_arrangements`. F26 uses that total. Neither may change a confirmed order's goods prices.
