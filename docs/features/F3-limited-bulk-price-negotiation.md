# F3 — Limited Bulk Price Negotiation

**Krishi Bondhu · BRAC University CSE470 · Group 8 · Emon · Sprint 3, ending 13 December 2026**

Proposed repository path: `docs/features/F3-limited-bulk-price-negotiation.md`. This is a build specification. Emon reports F2 and F8 implemented. The supplied staging handoff predates those completions. Verify routes, migrations, roles, units, and F25 §5 against the current checkout. Section 22 is the implementation prompt. Section 24 is for evidence after the build.

## 1. What a successful demonstration looks like

Karim lists potatoes at ৳40/kg, allows offers from 50 kg and privately sets his lowest acceptable unit price. Tania opens the existing crop detail page and offers ৳35/kg for 100 kg. Karim sees **Respond to offer** in his inbox and counters at ৳37/kg. Tania sees the original offer, the counter and the exact proposed goods subtotal of ৳3,700. She accepts. Both see the same dated agreement. Neither the listing quantity nor the seller's public price changes. Another buyer cannot see this thread.

Repeat that journey from a farm-supply product using a farmer account as purchaser and the product's owner as seller. Both flows should produce the same kind of agreement that F5 can later convert to an order. In the viva, demonstrate a rejected price, a successful counteroffer and the saved unit price after the public listing changes.

## 2. Requirement and delivery constraints

**R3** requires farmers to set a private minimum, buyers to offer between that minimum and the listed price, farmers to accept, reject or counter, and the system to save the agreed price. The SRS assigns `CropListing`, `PriceOffer`, `NegotiationPage` and `NegotiationController`. The approved feature document also describes quantity-based bulk discounts. The public quantity threshold plus a negotiated per-unit price implements that behavior without inventing discount tiers. R25 and the latest sprint plan require the same capability for farm supplies. Small purchases keep the fixed-price path.

Use the existing Laravel MVC app, Blade, custom design tokens/components, plain JS enhancements and MySQL/InnoDB. The supplied baseline is Laravel 13/PHP 8.4/MySQL 8.4. Honor the checkout's lockfile and course rules. Implement the assessed price validation, turn handling and agreement logic in project code. Keep the established English/Bangla experience, session auth, policies, version checks and staging workflow.

## 3. Decisions and their rationale

| Product question | Proposed decision |
| --- | --- |
| What does “limited” mean? | The item must be eligible for bulk purchase and each quoted unit price must fall inside the seller's inclusive range. R3 specifies no number of rounds. Allow alternating responses while terms stay valid. |
| What can change in the thread? | Unit price alone. Fix item, purchaser, seller, quantity, unit and currency at opening. To change quantity, end the open thread and start another. |
| What qualifies as bulk? | The owner publishes a minimum quantity in the listing's native unit. The lowest acceptable unit price remains private. No universal kg threshold, assumed bundle size or cross-unit conversion. |
| How many active threads? | At most one per purchaser and item. A second buyer can negotiate independently. A second click by the same buyer reopens the existing conversation. |
| Which event fixes the price? | The recipient accepts the current proposal. Agreement terms come directly from its saved price and fixed quantity. An offer, counter or bid selection cannot also trigger acceptance. |
| When does stock change? | F5 checks available stock at order confirmation. Several agreements may exist for the same stock. Tell both parties the agreement guarantees a price for the recorded terms, subject to order availability. |
| What if terms change? | A change of seller, currency/unit, listed price, threshold, floor, publication eligibility, or insufficient available quantity prevents completing old terms. Section 13 explains safe restart. Unrelated text or image edits need not end a negotiation. |
| What ends a thread? | Accept, decline, purchaser/seller withdrawal of their outstanding proposal, or loss of eligibility. No scheduled expiry in this proposal. If F25 §5 or an approved team contract specifies an expiry or turn cap, apply it consistently and document that decision. |

## 4. Scope and adjacent features

| Feature | Integration boundary |
| --- | --- |
| F1 crop listings | Add owner bulk settings to the existing editor and a real offer action to eligible public detail pages. Keep existing create/edit, visibility, private images and stock semantics. |
| F2 crop search and bulk requests | Preserve search, request board, farmer bids and awards. F3 starts from a seller-owned item. An F2 award already records its own terms and does not open an F3 thread. |
| F25 agricultural products | Read Jarif's real public shop/product route, quantity rules, owner scope, public threshold, private floor and version. Wire its detail page into the same negotiation service. Retain its publication and stock checks. |
| F5 cart, order and stock | Publish a private accepted-agreement lookup (§15). F5 owns conversion, availability, order identity and stock mutation. Use a live F5 integration only when its contract exists. |
| F4, F26 | The subtotal covers goods only. Delivery, packaging, fees, payment and receipts are downstream. |
| F21 worker wage negotiation | Separate actors, data, units and rules. No shared business tables or route changes required. |

Chat, attachments, bidding against other buyers, automated discounts, auctions, notification infrastructure and a public offer feed are outside this sprint slice. In-app inbox links suffice.

## 5. Actors and access

| Person | Entry and permitted actions |
| --- | --- |
| Guest | View an eligible public product, its listed price and its bulk threshold. The offer entry leads through the existing sign-in flow. |
| Crop buyer | Open and read their own crop negotiation; respond when the farmer has countered. |
| Crop farmer | Configure their crop terms and respond to offers on their own crops. A farmer who also has buyer permission can negotiate on another farmer's crop. |
| Farm-supply purchaser | Use F25's documented purchase eligibility. R25 explicitly supports farmers buying supplies. Preserve any other purchaser access explicitly granted by F25. |
| Farm-supply seller | Configure F25-owned terms and respond as owner of that product. |
| Unrelated account | No thread, price history, accepted terms or inbox counts for other participants. Return the project's private-resource 404. |

Parties are **account IDs**, irrespective of how many roles each account holds. Block bargaining with oneself. Derive the merchant from the authorized item. Being an admin, having the right role, or guessing a thread ID grants no participant access through these routes. Keep any separate, documented moderation policy independent.

## 6. Routes and navigation

The handoff names `marketplace.offers.store` and `negotiations.show` but does not supply the complete F3 route list. Capture the actual verb, URI, name, parameters, controller and middleware using `php artisan route:list` before editing. Preserve every matching planned route, including dedicated counter/accept routes if present. The following paths marked *proposed* are fallbacks only. Document actual paths in §24 and `docs/IA.md`.

| Operation | Name or fallback | Access and effect |
| --- | --- | --- |
| Crop offer entry | Existing crop detail `marketplace.show` → `marketplace.offers.store` | Public GET, then authenticated POST scoped to the item in the existing route. |
| Supply offer entry | Existing F25 product detail → F25 planned offer POST; fallback `POST /shop/products/{product}/offers` | F25 purchaser; same opening service, resolve product through F25's published scope. |
| Recover and find threads | Proposed `GET /negotiations`, `negotiations.index` | Participant's inbox, with All, Your turn and Completed states. Link from buyer/farmer/seller navigation in the existing shell. |
| View and respond | Existing `negotiations.show` | Participant-only GET. Show terms, chronological proposals, current actor and available actions. |
| Counter, accept, decline or withdraw | Reuse existing action routes. Where absent, proposed `POST /negotiations/{negotiation}/responses`, `negotiations.responses.store` | Participant POST with allowlisted action, expected version and form token. Server derives turn and validates the action. |
| Owner settings | Existing F1 edit/update and F25 product settings | Reuse existing authenticated forms, versions and policies. |

Keep F2 navigation and the fixed-price cart entry intact. Remove planned badges and JS interception only from F3 actions that now work. After a write, redirect to the canonical private thread. Every button works as a normal HTML form or link with JS disabled.

## 7. Negotiation lifecycle

| Saved state | Who may act | Action → resulting state |
| --- | --- | --- |
| New offer | Eligible purchaser | Submit a valid initial price → **Waiting for seller** |
| Waiting for seller | Seller | Accept → **Agreed**; decline → **Declined**; counter → **Waiting for buyer** |
| Waiting for buyer | Purchaser | Accept → **Agreed**; decline → **Declined**; counter → **Waiting for seller** |
| Either waiting state | Author of the latest outstanding proposal | Withdraw → **Withdrawn** |
| Either waiting state with invalid commercial terms | System during a write or authorized restart | **Unavailable**; preserve history. New terms require a fresh offer. |
| Agreed / Declined / Withdrawn / Unavailable | Neither can change the outcome | Read-only history. After agreement, F5 may record a separately authorized order. |

At any time only the **recipient of the latest proposal** can accept, counter or decline. A counter replaces the actionable proposal and leaves the previous price visible in the timeline. Disallow an unchanged counter and guide the recipient to Accept. The last proposer can withdraw if the thread remains open. A buyer starting again after a decline creates a new thread with a new opening form token. Use existing per-account throttles to control repeated submissions.

## 8. Frontend information architecture

| Screen | Content in reading order | Primary action |
| --- | --- | --- |
| Owner listing editor | Listed price and unit → Enable bulk offers → Public minimum quantity → Private lowest unit price → field-level help | Save through existing versioned edit. Label both values with their visibility. |
| Public detail | Item → listed price/unit → available quantity → “Bulk offers from 50 kg” → quantity and offered unit price | **Send bulk offer**. Under threshold show the fixed-price path. If bulk is disabled or unavailable, omit the offer form. |
| My negotiations | Tabs or filters → item title → quantity → latest proposal → “Your turn” or “Waiting for seller/buyer” → last update | Open thread. Honest empty state links to the relevant marketplace/shop. |
| Thread | Status and next actor → item, quantity and unit → latest unit price and goods subtotal → response controls → timestamped history | Recipient can accept, counter or decline. Last proposer sees withdrawal. Accepted thread opens its agreement summary. |
| Agreement | Accepted date/time → item at agreement → parties by allowed display labels → fixed quantity, unit, BDT/unit and goods subtotal → order availability message | Use verified F5 entry when available. Otherwise show “Price agreed. Ordering is coming in F5.” |

Price actions should read **Accept ৳37/kg for 100 kg**, **Send counteroffer**, **Decline offer**. Show the full consequence before submitting acceptance, decline or withdrawal; a server-rendered confirmation step or clearly labeled confirmation form is sufficient. On mobile put **Your turn**, quantity and current price above the timeline. Keep the status visible after redirect. A toast alone is insufficient for a saved agreement or a validation error.

## 9. Values, validation and private-price handling

- Enable crop negotiation only when both settings are present. Public threshold must be positive and representable in the item's unit. Private floor must be positive and at most the listed unit price. At configuration time use the existing stock/edit contract; if stock later falls below the threshold, keep the stored settings and show the item as bulk-unavailable. Disable bulk explicitly and never invent a floor for existing rows.
- On open and counter, validate a positive exact price with at most two decimal places and inclusive bounds. On open validate quantity ≥ threshold and ≤ available stock, inclusive. F1 supports up to three quantity decimals, with whole pieces only. For F25 use its actual unit and precision rules. Accept reads the saved amount; it does not accept a client-supplied price. Reject unexpected quantity changes on response.
- Compare using DB decimals or exact scaled integers within a checked range. For example, 50.125 kg × ৳37.25 = ৳1,867.15625, displayed as ৳1,867.16. Compute in exact arithmetic and round the displayed BDT goods subtotal once to two decimals using the existing F5 convention, defaulting to half up. Keep original unit price and quantity. Verify multiplication fits the selected type for both catalogs.
- The public price and threshold may appear in HTML. The private floor belongs only to authorized owner settings and server-side validation. Build explicit public and participant view data. Exclude the floor and owner-only inputs from serialized models, JS data, HTML constraints, URLs, logged request bodies, validation-message parameters and agreement snapshots.
- Give actionable errors for public constraints, such as “Bulk offers start at 50 kg” or “Enter a price at or below the listed price.” For a price below the private floor, say “This offer cannot be submitted. Try a different unit price.” Never return the bound, recommended minimum, distance to it or different failure details that encode it. A buyer can infer some information from which offers succeed. Test throttling of unsuccessful attempts as well as successful writes.

## 10. Accessibility, language and design system

Reuse existing price, field, badge, alert, list-row, button and layout components after inspecting their APIs. Use semantic design tokens, native labels, a chronological list for the timeline, and text for “Your turn”, “Waiting”, “Agreed” and “Unavailable”. Keep the amount, BDT and unit together. Distinguish unit price from total in every language.

Examples for fluent review: **Make a bulk offer** / **পাইকারি দামের প্রস্তাব দিন**, **Counteroffer** / **পাল্টা প্রস্তাব**, **Agreed unit price** / **সম্মত একক মূল্য**, **Only you can see this minimum price** / **এই সর্বনিম্ন দাম শুধু আপনি দেখতে পারবেন**. Use the project's translation and digit helpers. Use `Asia/Dhaka` for display, UTC for persisted event times. Preserve safe inputs after validation, focus the error summary, associate messages with fields and retain a visible keyboard focus indicator. Test 360 px, English/Bangla, both themes, keyboard and no JS. Use the project's numeric input convention and document whether Bangla-digit entry is normalized server-side.

## 11. Laravel MVC responsibilities

| Component | Responsibility |
| --- | --- |
| CropListing / AgriculturalProduct | Own seller identity, published scope, unit, stock, public price and bulk settings. Keep private fields off public presenters. |
| PriceOffer | SRS model for one negotiation thread. References one catalog item and two parties; stores fixed terms, lifecycle and version. |
| Offer events | Append-only sequence recording proposal, counter, acceptance, rejection, withdrawal or unavailability. Each proposal records its author and per-unit price. |
| NegotiationController + Form Requests | Resolve the route's catalog type, authorize actor, validate allowed inputs, invoke service, render or redirect. Existing catalog controllers retain settings forms. |
| PriceOfferPolicy | Participant-only reads, eligible purchaser opens, owner-based response, actor/turn checks. The service rechecks state under lock. |
| NegotiationService | Resolve and lock the concrete item; check bounds and current terms; open, respond, finalize and return agreement. Two small catalog-specific lookups can feed the same rules. |
| NegotiationPage in Blade | Render server-calculated state and allowed actions. One shared thread page for crops and supplies. |

No need to introduce a new generic commerce framework. Put the few differences between the crop and supply models in named functions that are easy to trace in a viva.

## 12. MySQL schema and migration

Inspect physical names, unsigned types, deletion policy and precision first. Use additive migrations. No backfill should enable negotiation on legacy crops without the farmer's choice.

| Entity | Proposed fields and integrity |
| --- | --- |
| Existing crop listings | Nullable `bulk_min_quantity` matching native quantity precision and `bulk_min_unit_price` matching listed unit price. Paired-null or both positive; floor ≤ listed price. Whole-piece validation follows F1. Preserve old clients' settings on unrelated edits. If reducing listed price would invalidate the floor, require the owner to correct it or explicitly disable offers in the same edit. |
| Existing agricultural products | Reuse F25's fields and constraints. Confirm enabled/disabled convention, public visibility, seller FK, stock and rounding in §5 of Jarif's spec. No duplicate settings table. |
| `price_offers` | ID, buyer/seller FKs, nullable crop FK, nullable supply-product FK; exactly one item FK set. Fixed item name, native unit, currency, quantity, listed unit price at opening; terms revision (§13), state, version, opening submission token, timestamps. Parties must differ. Snapshot fields support historical display after item removal. |
| `price_offer_events` | ID, thread FK, sequence, event kind, actor FK (nullable for system outcome), exact proposed unit price when applicable, response token when user-submitted, timestamp. Unique (thread, sequence) and (thread, response token). Opening event and thread are created atomically. |
| Accepted outcome | On thread: accepted proposal event reference, agreed unit price and accepted timestamp, set together only on acceptance. Derive quantity and unit from immutable thread terms. Acceptance service must verify the event belongs to this thread and is the latest proposal. A DB constraint for the same-thread reference is desirable if compatible with the team's migration conventions. |

Restrict deletion of referenced commercial records or follow existing soft deletion. Check F25 deletion behavior before adding a restrictive FK. If current hard deletion is an approved workflow, keep it working with the team's agreed archival strategy, preserving agreement identity and snapshots. A new cascade deleting negotiation history would violate the agreement contract.

Use indexes for purchaser and seller inboxes, such as `(buyer_id, updated_at, id)` and `(seller_id, updated_at, id)`, and the event sequence index for history. Opening UUIDs are unique per purchaser. Enforce one active thread per buyer and item with nullable `open_slot` set to 1 while waiting and NULL once terminal, plus unique indexes on `(buyer_id, crop_listing_id, open_slot)` and `(buyer_id, agricultural_product_id, open_slot)`. Enforce the state/slot relationship with a generated column or CHECK. This exploits MySQL allowing multiple NULL entries in a unique index. Avoid redundant FK indexes; inspect actual query plans with representative data. Add a separate order link in F5 only when order storage exists.

## 13. Transactions, stale terms and repeated submissions

**Opening.** Authenticate and resolve the requested catalog through its fixed route. Start a transaction, lock the item's real row first, then check publication, buyer eligibility, seller identity, bulk settings and stock. For a retry by the same buyer, compare the existing opening token and normalized original payload. Same operation returns the original thread; a reused token for different terms receives a conflict. Check any existing open thread for this buyer/item. If still eligible, return its link and explain that a new price was not sent. If genuinely stale, close it and record why in generic terms before creating a fresh valid offer. Append opening event and save thread together. Handle unique-key races by fetching the actual winner, never duplicating the event.

**A response.** Use a participant-scoped lookup to find the source item; enter the transaction, lock item → thread in the same order on every write and re-read the current rows. Recheck subject, actors, expected version and actionable state under lock. Track response UUID and normalized action, actor and submitted fields. A replay of the same committed action returns the saved result; a token reused for a different payload conflicts. Compare the expected version after checking a legitimate replay. Deny wrong actor/turn. Validate the current terms and price, append one event, update state and increment thread version once. On accept, copy the latest saved proposal price and event ID into the immutable agreement. Commit together. On error, no partial agreement, stock change or duplicate event.

**Commercial changes.** Prefer an existing commercial terms revision if both catalogs support it. Otherwise add a small negotiation-terms revision where appropriate, incremented by the owner update transaction when price, unit, owner, floor, threshold or enablement/visibility materially changes. Recompare the current stock against the fixed quantity on every actionable write. Terms changed and subsequently restored still require a new offer. If broader catalog versions are the only feasible shared contract, use them conservatively, clearly document which unrelated edits force restart and test that behavior. Do not copy a private floor into publicly readable history just to detect edits.

On a changed revision, a hidden/removed item or insufficient stock, show a read-only unavailable notice. On attempted acceptance/counter or eligible restart, recheck under lock and persist the terminal outcome. Commit this invalidation before returning the conflict page; throwing inside the transaction would roll it back. A GET can display effective unavailability without mutating data. A participant may still decline or withdraw an outstanding thread to close it without a purchase. Distinguish price changes from a stale browser tab in the UI without disclosing which private setting changed. An already accepted agreement retains its terms if the item is later repriced.

## 14. Query design and page cost

Scope the inbox to the current user as buyer **or** seller, grouped before applying state filters. Derive “Your turn” from the waiting state and that user's party ID. Order by most recently updated, then ID; use the project's 12-per-page convention. Fetch list cards from snapshot columns. Avoid loading event histories, private seller settings, photos or all users on the index. If displaying latest price, batch-load the latest proposal, or use a tested indexed subquery. For private detail, load one authorized thread and a bounded page of events ordered by sequence. Always show the current actionable price and version even on older history pages.

Measure a near-empty page and a full page. Record observed query counts and EXPLAIN the inbox and timeline queries against the designated test data. An increase from one to twelve rows should not produce one extra query per row. Use familiar repository patterns before adding caching.

## 15. Agreement handoff, privacy and defensive review

Expose a small server-side operation, for example `acceptedForOrder(actor, offerId)`. It requires the purchasing participant and an agreed F3 thread. Return a typed source reference, catalog item kind and ID, buyer and seller IDs, snapshot item name, quantity, unit, currency, exact agreed unit price and acceptance time. Ignore client-supplied totals or merchant identity. Other participants can use their read-only thread view; only the purchaser starts conversion through F5.

F5 must check prior conversion, current sellability and stock, then create the order and deduct stock atomically using its own service. Require a unique F3 source reference at conversion so an agreement cannot generate two orders. Preserve the agreed unit price through a later ordinary price change; changed unit/identity, insufficient stock or unavailable product must block conversion or require a new agreement. Keep F2 award IDs and F3 agreement IDs namespaced. If F5 already handles agreements, integrate with its actual contract. If absent, test the read-only handoff directly and display the saved terms with the F5 availability message.

Review GET and POST policy coverage, participant-scoped queries, CSRF, server-derived term fields, private prices, rate-limited validation failures and double submissions. Check whether F2 list/search results, F1 public views, F25 shop serialization or shared components accidentally expose the newly added crop floor. A buyer who also owns other listings must never see this merchant's private settings. Keep public names and contact details within existing app disclosure rules.

## 16. Failure and recovery behavior

| Situation | What the person sees | Outcome to verify |
| --- | --- | --- |
| Bulk quantity below threshold | Public minimum plus fixed-price option if available | No offer opened |
| Offer below private floor | Generic unit-price error in the form | No new thread/event; no floor leaked |
| Older browser tab | “This offer has changed. Review the latest proposal.” along with a reload link | 409; newer state preserved |
| Duplicate click or connection loss | Reopen My negotiations or retry same form | One operation; original thread or agreement recovered |
| Seller hides item or terms become invalid | “This item is no longer available on these terms.” | Private history remains; no actionable stale price |
| Two responses race | Winning outcome and updated thread on reload | Exactly one transition from that version |
| Acceptance succeeds before F5 exists | Goods subtotal and agreed terms remain readable | No order, reservation or payment implied |

## 17. Acceptance matrix

Use the real named routes and isolated MySQL test database. Verify response content, stored events, state/version, stock and agreement fields. Implement comparisons using exact numbers.

| ID | Exercise | Expected result |
| --- | --- | --- |
| T01 | Enable crop bulk pricing, edit unrelated F1 fields, disable it; migrate an older listing without settings. | Correct owner settings persist; old and disabled listings remain fixed-price; no fabricated floor. |
| T02 | Submit half-configured settings, zero values, minimum greater than list, public price reduction below existing floor, private settings on someone else's item. | No invalid combination persists; owner policy blocks foreign edits. |
| T03 | On both catalogs try just below threshold, exactly threshold, exactly stock, above stock, fractional piece, excess precision and valid fractional units. | Inclusive quantity bounds and each catalog's unit rules hold. |
| T04 | Try 0.01 below private floor, at floor, at public list, and 0.01 above list. Check public detail, errors, private participant view, receipt and any JSON JS data. | Boundary prices accepted; invalid ones rejected; no floor field or bound appears on buyer surfaces. |
| T05 | Eligible buyer opens → merchant accepts the first proposal. Repeat with decline. | Correct terminal state and timeline; agreement only on acceptance. |
| T06 | Buyer offers → seller counters → buyer counters → seller accepts. Also test buyer accepting or declining merchant's counter. | Only the latest proposal is actionable; actor, amount, turn and sequence are accurate. |
| T07 | Attempt self-offer, wrong catalog role, cross-thread action, nonparticipant read, behalf-of-another submission, own-proposal acceptance or out-of-turn counter. | No unauthorized action, history, amounts or counts. Private foreign thread returns 404. |
| T08 | Valid F25 farmer negotiates a supply product with its seller. Multi-role account opens a crop offer on another farmer's item. Confirm a buyer's F2 award is unrelated. | Correct catalog role/owner; no surrogate bids or changes to F2 awards. |
| T09 | Retry create with same token, with changed payload, then with a new token while same thread is active. | Original operation recoverable, mismatched replay conflicts, one active thread and one opening event. |
| T10 | Retry accepted/countered response, attempt token reuse by the other party and submit an older tab. | No duplicate event or version bump. Different payload/actor cannot reuse prior success. Stale tab gets 409. |
| T11 | Hide item, change floor/list/unit, reduce stock below quantity. Also test a harmless edit under chosen revision strategy. | Invalid terms cannot be accepted; authorized fresh offer can proceed when eligible. Actual revision behavior is documented. |
| T12 | Accept using altered client price/quantity or obsolete proposal. Reprice after genuine acceptance. | Saved amount comes from latest stored proposal and remains immutable. Exact 50.125 × 37.25 displays ৳1,867.16. |
| T13 | Two independent MySQL connections submit accept vs withdraw, or accept vs counter, at one version. Separately race two first offers for the same buyer/item. | Exactly one transition wins; at most one open thread for the pair; database and history agree. |
| T14 | Overlap listing update with acceptance or product stock reduction. | Result corresponds to one serial order. A completed agreement is immutable; an invalidated proposal cannot subsequently commit as accepted. |
| T15 | Two buyers negotiate the same stock; inject a failure between event insert and state update in a test transaction. | Threads stay private and independent. No F3 stock reduction. Forced failure leaves neither partial state nor orphan event. |
| T16 | Accepted, pending, rejected, other-buyer and F2 source passed to F3 handoff. | Only the purchasing party's accepted F3 terms qualify. If F5 is present, repeat conversion and verify one order and one stock deduction. |
| T17 | Browse full inbox/history, page both directions, sign in as unrelated person, compare query logs. | Stable ordering, accurate turn filters, bounded queries and no cross-user data. |
| T18 | Disabled JS, mobile width, keyboard-only, English and Bangla; invalid and accepted flows on both catalogs. | Usable forms and feedback, readable amount/unit, translated states and accessible controls. |
| T19 | Re-run demo fixtures after manually responding; run existing F1/F2/F25 tests plus project checks including F8. | Demo survives rerun. Record the actual suite results and any unrelated failures separately. |

A stale-tab test and a true overlap test answer different questions. For concurrency evidence, use two connections to committed test fixtures and a controlled overlap. Read back final state after both transactions finish. Record any unexecuted cases as pending.

## 18. Manual review and viva

Ask a teammate to start from the marketplace, obtain a counter in a second session, and explain aloud what they are accepting. Can they identify **100 kg**, **৳37 per kg**, **৳3,700 goods subtotal**, who acts next, and whether an order exists? Repeat once from the supply shop. Check long item names, a one-paisa edge, screen-reader labels, Bangla wrapping, keyboard focus, light/dark and the fixed-price case.

Questions Emon should be able to answer from the diff:

- Why does a buyer's F2 request lead to a Bid while a seller's existing listing leads to a PriceOffer?
- Which information can the farmer publish safely? Where is the private price comparison performed, and what can a buyer infer by trying several amounts?
- Which row is locked first, and how does it stop an old offer being accepted after a commercial change?
- How do two clicks produce one agreement? What prevents two different buyers from consuming the same stock in F5?
- How can one timeline support both suppliers and crop farmers without mixing their permissions or units?

## 19. Local demo fixtures

Use existing local-only demo accounts, cached crop/supply photos and the project's documented seed command. The handoff lists Tania Rahman (buyer, **01700000006**), Karim Mia (farmer, **01700000001**) and Nasrin Akter (farmer + buyer, **01700000005**) with local demo password `password`. Discover the seeded F25 seller account from `docs/demo-assets.md`; verify all logins and item IDs in the running checkout. No production demo credentials or public data imports.

| Fixture | Suggested local data | Demonstrates |
| --- | --- | --- |
| Karim's eligible potato lot | ≥150 kg available, ৳40/kg listed, 50 kg threshold, private demo floor ৳32/kg in owner/fixture context only | Tania offers 100 kg at ৳35, Karim counters ৳37, Tania accepts |
| Fixed-price crop | Existing published crop with no settings | Public crop still works, no bulk form |
| Eligible F25 supply | Reuse an existing seller product with valid settings and sufficient stock. Choose illustrative offer amounts from its real terms. | Nasrin negotiates as purchaser using the same thread UI |
| Open or countered demo thread | Deterministically seed one recoverable example; keep a fresh pairing for the live walkthrough | Empty, pending and “Your turn” inbox behavior |

Use stable fixture identifiers, plus the project's existing local environment guard. Never retarget a manually edited real listing by its name. Seed twice without duplicating a thread or changing a farmer's manual response, private floor or stock. Document verified URLs, phones, item references and fresh/reset-free alternatives for a second demo. Avoid logging private floors or embedding fixture settings in public demo pages.

## 20. How Emon tests it in the browser

1. On the intended local database, follow setup, run `php artisan migrate`, then the documented local demo seeder. The supplied baseline command is `php artisan db:seed --class=DemoSeeder`. Use two browser profiles to keep Karim and Tania signed in independently.
2. As Karim, open the potato listing editor. Confirm the 50 kg public threshold and private setting in §19. As Tania, find the same listing via F2 search. Inspect the public detail and offer form; the buyer sees the listed price and threshold.
3. Try 49 kg, then a test price below the demo floor. Compare their error messages. Submit **100 kg at ৳35/kg**. From Karim's inbox counter **৳37/kg**. Confirm Tania now has the turn, review the goods subtotal, and accept. Refresh both browser profiles. Each shows one agreement and the same timeline.
4. Reopen the listing. The public unit price and stock should match the starting values. Open the agreement as an unrelated farmer; the app should hide it. Open two tabs on another pending thread and check stale recovery after one tab acts.
5. As Nasrin, visit the agricultural supplies shop and negotiate with a real seeded supplier. Verify native unit labels. Find both agreement entry points through normal navigation. Repeat a critical path in Bangla at phone width with JS off.
6. If F5 already exists, verify conversion with the dedicated F5 test fixtures. Otherwise verify the accepted summary and read-only handoff. Record which version you demonstrated and the fixture IDs and routes used.

## 21. Build sequence and team workflow

1. Read the team's workflow. Locate the Sprint 3 F3 issue or follow the repo rule for an absent issue. Use the `emon/` branch convention and correct staging baseline. Record whether Emon's completed F2/F8 changes are already merged. Preserve the worktree and all teammate changes.
2. Trace the crop make-offer placeholder, F25 §5 settings/shop, actor policies, catalog writers, and planned negotiation routes. Reconcile proposed names and schema with the existing contract before edits. Coordinate F25-owned model/controller/view changes with Jarif under the shared-file rule.
3. Build owner settings plus public visibility and privacy tests. Add the additive schema, then deliver the crop opening → seller response → buyer acceptance slice. Reuse the same engine for the F25 shop and run both paths end to end.
4. Finish the inbox, translated feedback, agreement lookup, fixtures and tests. Run focused tests on `krishibondhu_test`, then `composer check` and the browser checks actually available. Never use destructive migration or reset commands against development/staging data.
5. Update `docs/IA.md` §5 and change log, `docs/srs.md` status and revision, `docs/demo-assets.md`, `docs/ai-usage.md`, and affected F1/F25 or architecture contracts. Shared changes likely include `routes/modules/marketplace.php`, actual F25 route module, listing/product editors and details, navigation and `lang/bn.json`. Keep edits tight. Teammates run pending migrations after pulling staging.
6. Put evidence in §24, prepare a PR to staging and follow required student confirmation before an agent-performed merge. Release remains with the team's release process.

## 22. Copy-ready prompt for Claude Code

Place this document at `docs/features/F3-limited-bulk-price-negotiation.md` and give the following prompt to the coding agent in the repository.

~~~text
I am Emon (branch prefix emon/). I have implemented F2 and F8. Implement my Sprint 3 F3 / R3, Limited Bulk Price Negotiation, in the existing Krishi Bondhu Laravel project using docs/features/F3-limited-bulk-price-negotiation.md. Cover crop listings and agricultural supplies as required by the sprint plan and F25 §5.

Read AGENTS.md, CONTRIBUTING.md, docs/workflow.md, project-context, architecture, design-system, IA, SRS, setup, third-party, AI-usage and demo-assets docs in their current paths. Read the F1/F2 implementation records, F25-agricultural-product-sales.md §5, and any existing F5 agreements/order contract. Inspect branches/worktree, lockfiles, actual routes, migrations, role/policy checks, catalog writers, product and crop views, tests, demos and current staging changes. Follow the team issue and emon/ branch workflow. Preserve unmerged and teammate work. Coordinate shared files and F25 changes according to the repo rules.

First give me a concise implementation map including actual route verbs/paths/names, owner and purchaser eligibility for each catalog, private bulk fields already present, the chosen commercial-version rule, F5 availability, and affected shared files. Continue with reversible choices in F3 scope. Raise only material unresolved conflicts. Keep Laravel MVC, Blade, plain JS, custom components, English/Bangla, MySQL and course-compliant first-party negotiation logic.

Build the owner crop bulk settings safely for old listings. Reuse the F25 settings and units. Implement listing entry on both detail screens, an authenticated participant inbox, chronological private thread, alternating offers/counters, accept/decline/withdraw, immutable agreement and a read-only F5 handoff. Validate both inclusive price bounds and bulk/stock eligibility on the server. Never send the private floor in buyer HTML, JS, error messages or shared model payloads. Keep the quantity/unit fixed in a thread. Only the intended recipient may accept the latest saved price. Support eligible multi-role accounts; block self-negotiation and unrelated reads/writes.

Use additive migrations, exact decimal arithmetic, transactions with item-first lock order, version checks, actor-scoped replay handling and a DB guarantee of one open thread per buyer/item. Preserve agreement terms across repricing and handle changed commercial terms and stock while a negotiation is pending. Keep stock, ordering and payment in their own features. Distinguish F2 Bid/award from F3 PriceOffer/agreement. Integrate with F5 only if its real contract is present; otherwise show a truthful saved-agreement message.

Provide reproducible local demos for Tania and Karim and for a farmer purchasing an F25 supply from its actual seeded seller. Reuse existing cached images and accounts. Document verified local URLs, phones, fixture IDs, commands, private-owner setup, and clicks. Run the §17 tests on the designated MySQL test DB, real two-connection race tests if available, relevant F1/F2/F25 regressions and composer check. Verify public/private data, Bangla, keyboard, 360 px and no-JS behavior. Report exactly which tests, browser inspections, concurrent sessions and query measurements ran.

Review the final diff independently against R3/R25 and the acceptance matrix. Fix material issues and record deviations and untested cases. Update living docs, AI disclosure and §24. Finish with a Start here demo, files/routes/migrations, test results, F5 contract, viva explanation, outstanding risks, and a PR description for staging. Follow the student-confirmation rule for merges. Do not release, deploy or reset the development database.
~~~

## 23. Requirements and engineering references

- Group 8 approved feature document, *Direct Crop Marketplace & Price Negotiation*, and *CSE470 SRS Template Group 8*, §4, R2/R3/R5/R25. R3 defines private limits, offers, counteroffers and the saved price. R25 extends bargaining to agricultural supplies.
- *Krishi Bondhu: remaining features, Sprints 2–4*, pp. 1–2, assigns F3/F5 to Emon and identifies the F25 dependency. `context(1).md` §§4, 5 and 7 records catalog fields, the two known route names, existing demo accounts and team conventions. Compare with current `docs/features/F25-agricultural-product-sales.md` §5 and the implemented F2 record.
- Laravel policies and scoped authorization. [Laravel authorization](https://laravel.com/docs/13.x/authorization)
- Row-lock behavior for the item-first transaction. [MySQL 8.4 InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html)
- Accessible feedback after failed or successful submissions. [W3C WAI form notifications](https://www.w3.org/WAI/tutorials/forms/notifications/)

## 24. Implementation record

**Status: implemented on branch `emon/f3-bulk-negotiation` (issue #53), 2026-12-04, built with Claude Code at Emon's request
(see [ai-usage.md](../ai-usage.md)). Merged into `staging` in PR #54.** F2 (PR #50) and F8 (PR #52) were already merged into
`staging` when this branch started. The crop and supply workflows both ran end to end (tests and a signed-in smoke run,
§24.6). Not yet checked in a real browser: §24.7.

### 24.1 What was found before building

- **Routes** (all existed on `PlannedController`, URIs and names kept): `POST marketplace/crops/{listing}/offers`
  `marketplace.offers.store`, `POST shop/products/{product}/offers` `shop.offers.store`, `GET negotiations`
  `negotiations.index`, `GET negotiations/{negotiation}` `negotiations.show`, `POST negotiations/{negotiation}/counter|accept|reject`.
  No withdraw route existed, so **`POST negotiations/{negotiation}/withdraw` `negotiations.withdraw` was added**. The
  fallback `negotiations.responses.store` (§6) was not needed. All are behind `auth`; offers are limited to 10 per
  minute per account (successful or not) and replies to 30.
- **Who buys:** F25 defines no purchaser role and IA §2 says any signed-in account can buy, so any signed-in account
  may open a negotiation on either catalog, except on its own item (403). Parties are account ids; a farmer who also
  buys (Nasrin) sells on one thread and buys on another.
- **Private settings:** F25 already had `bulk_min_quantity` / `bulk_min_unit_price` (hidden from `toArray()`, CHECKs,
  minimum ≥ 2 units). Crop listings had none: the same two columns were added, nullable, so every older listing stays
  fixed price.
- **F5:** not built (no Cart/Order model, cart routes still planned). F3 ends at the agreement plus a read-only handoff.
- **F25 §5:** no expiry or turn cap. None was added.

### 24.2 Schema (migrations `2026_12_04_100000`, `2026_12_04_100001`)

- `crop_listings`: `bulk_min_quantity` DECIMAL(12,3) NULL, `bulk_min_unit_price` DECIMAL(10,2) NULL (CHECK: both or
  neither, positive, minimum ≤ `price_per_unit`, whole for `piece`), `terms_revision` (default 1).
- `agricultural_products`: `terms_revision` (default 1). F25's own columns are reused, nothing duplicated.
- `price_offers`: buyer, seller, exactly one of `crop_listing_id` / `agricultural_product_id` (CHECK), copied
  `item_name`, `unit_code`, `currency` (BDT), `quantity`, `listed_unit_price`, `terms_revision`; `status`, `open_slot`,
  `current_unit_price`, the agreement (`accepted_event_id`, `agreed_unit_price`, `agreed_at`, all or none, only when
  `agreed`), `closed_at`, `version`, `submission_token`. Unique `(buyer_id, submission_token)`, unique
  `(buyer_id, crop_listing_id, open_slot)` and `(buyer_id, agricultural_product_id, open_slot)` (one open thread per
  buyer and item), inbox indexes `(buyer_id, updated_at, id)` and `(seller_id, updated_at, id)`. CHECKs tie `open_slot`
  and `closed_at` to the status and keep `current_unit_price ≤ listed_unit_price`.
- `price_offer_events`: append-only timeline (`sequence`, `kind`, `actor_id` NULL only for "unavailable",
  `unit_price` for offer/counter/accept, `response_token`). Unique `(price_offer_id, sequence)`,
  `(price_offer_id, response_token)` and `(price_offer_id, id)`, the target of the thread's composite foreign key
  `(id, accepted_event_id)`, so the accepted proposal must belong to the same thread.
- Every foreign key restricts deletion (items are only soft-deleted); no private minimum is copied into F3's tables.
  Both migrations were run, rolled back and run again on the dev database.

### 24.3 Rules as built

- **Invalidation rule (§13):** `terms_revision` goes up in the same save whenever `price`, `unit_code`,
  `bulk_min_quantity`, `bulk_min_unit_price` or `status` (published/hidden) changes (`App\Models\Concerns\HasBulkOfferTerms`,
  a `saving` hook, so every writer does it, including F25's service without changing it). A thread remembers the
  revision it was opened with. Stock is not a term: it is compared live (`quantity ≤ stock`). Removed items are
  checked live (`deleted_at`). Text, photo and delivery edits, and writing the same price differently ("35" for "35.00"),
  keep the revision (tested). Changing a term and changing it back still needs a new offer.
- **Lock order:** the item row first, then the thread, on every write (opening, every reply). An owner's edit locks the
  same item row, so an edit and an acceptance take turns.
- **Turns:** the recipient of the latest proposal may accept, counter (a different price) or decline; its author may
  withdraw it. Replies check, in this order: participant (404), reply-token replay (same actor, action and price returns
  the saved result; anything else 409), version (409 "This offer has changed. Review the latest proposal."), still open
  (409), turn (403), and for accept/counter the current terms. If the terms changed, the thread is closed as
  "unavailable" and that is **committed** before the 409 page. Declining and withdrawing always work.
- **Prices:** inclusive `private minimum ≤ price ≤ listed price`, at most 2 decimals; quantity inclusive
  `threshold ≤ quantity ≤ stock`, at most 3 decimals, whole for counted units. Bangla digits are normalised on the
  server. Below the minimum, the buyer always gets "This offer cannot be submitted. Try a different unit price." (no
  amount). The seller sees their own minimum as a hint when countering and cannot counter below it.
- **Agreement:** the accepted price is copied from the saved latest proposal; a price or quantity sent with "accept"
  is ignored (tested). Subtotal = quantity × price in exact decimals, rounded once, half up: 50.125 × 37.25 →
  ৳1,867.16 (tested). An agreement keeps its terms after the item is repriced or sold short (tested).
- **F5 handoff:** `NegotiationService::acceptedForOrder(User $actor, int $offerId)` returns
  `source` (`f3_price_offer`), `source_id`, `item_kind` (`crop`/`supply`), `item_id`, `buyer_id`, `seller_id`,
  `item_name`, `quantity`, `unit_code`, `currency`, `agreed_unit_price`, `agreed_at`, for the buyer of an agreed thread
  only; anything else is "not found". F5 must still check stock and sellability, store `source_id` uniquely on the order
  (one order per agreement), and take stock in its own transaction. F2 awards are a separate table and id space.

### 24.4 Deviations from this specification

- Accepting has no separate confirmation step: the Accept button is labelled with the full terms ("Accept ৳37/kg for
  100 kg") and the sentence above it states the subtotal and that it cannot be undone (§8 allows "a clearly labelled
  confirmation form"). Decline and withdraw open a confirmation box first (`?confirm=decline|withdraw`), like F2.
- The agreement is shown on the thread page (no separate agreement route), with "Price agreed. Ordering is coming in F5."
- Parties are shown by role ("the farmer", "the seller", "the buyer"), never by name or phone, like F1/F2.
  Once the agreement becomes an order, both sides see them there ([F4 spec](F4-delivery-and-cost-calculation.md), D10).
- When a buyer's open thread is out of date and they send a new valid offer, the old thread is closed as unavailable
  and the new one opened in the same transaction. If the new offer is invalid, nothing changes (the old one still shows
  as unavailable on reading).
- A guest sees "Sign in to make a bulk offer" with a sign-in link; after signing in they land on the dashboard, not
  back on the item (the login page has no return address for a POST form).
- Timeline: 20 events per page, oldest first; the current price and actions are always above it.

### 24.5 Demo data (local only)

`NegotiationDemoSeeder` (in `DemoSeeder`): Karim's "Potato — Cardinal (red)" (400 kg, ৳40/kg, from 50 kg, private
minimum ৳32) for the live walkthrough, Salma's "Red onion — Taherpuri", and three threads (Tania's turn on the onion,
an agreement Nasrin ↔ Karim, Karim's compost offer waiting for Mitu). Ids, phones and clicks:
[demo-assets.md](../demo-assets.md#f3-demo-negotiations). On this computer's dev database the potato lot is
`/marketplace/crops/19`. Ran twice: nothing added the second time.

### 24.6 Evidence (what actually ran)

- **Feature tests** on `krishibondhu_test` (`tests/Feature/Negotiations/`, 54 tests): bulk settings and privacy (T01,
  T02), quantity and price bounds on both catalogs (T03, T04), accept/decline (T05), alternating counters (T06), access
  and turns (T07), farmer buying a supply and multi-role accounts (T08), opening retries and one open thread (T09),
  reply retries and stale tabs (T10), changed terms, hidden items and short stock (T11), the immutable agreement and
  1,867.16 (T12), a crash between the event and the thread update (T15), the F5 handoff (T16), the inbox (T17) and the
  demo seeder (T19). Three F1/F25 tests that expected the placeholder offer button were updated.
- **Two-connection race tests** (real MySQL row locks, committed data): accept racing a counter at the same version;
  two first offers by the same buyer (one open thread, one event); an owner's price edit racing an acceptance (the
  thread ends unavailable, never agreed). In each, the app's write waited for the other connection's lock, then
  re-checked and refused. Not separately tested: accept racing withdraw (same lock path).
- **`composer check`**: passed, 625 tests (3948 assertions), including all F1, F2, F25, F6 and F8 tests.
- **Signed-in smoke run** (no JavaScript, two sessions, dev server, `curl`): the §20 walkthrough. Tania's 49 kg and
  ৳31.99 offers were refused (sent back to the listing, no thread created; the exact messages are covered by the
  tests) and no ৳32 appeared in her pages; 100 kg at ৳35 opened the thread; it was in Karim's "Your turn"; Karim
  countered ৳37; Tania's page showed the subtotal (৩,৭০০ in Bangla, 3,700 in English) and she accepted; both saw the
  same agreement; a repeated accept added no event; an
  old tab got 409; Hamid (unrelated farmer) got 404; the listing still showed ৳40 and 400 kg; the Bangla page showed
  সম্মত একক মূল্য and ৩,৭০০.
- **Query counts**: the inbox page makes 5 queries (count, page, crop items, supply items, "your turn" count) and the
  test asserts 1 card and 12 cards cost the same; the thread page makes 3. `EXPLAIN` on the dev data: the timeline uses
  `price_offer_events_price_offer_id_sequence_unique` (ref); the inbox uses an index merge of the buyer and seller
  indexes plus a filesort, fine at this size (a UNION of the two sides would avoid the sort if it ever matters).

### 24.7 Not done or still open

- **No real-browser check yet:** 360 px layout, light and dark theme, keyboard focus order and a screen reader were not
  checked in this session. Emon to do this before the viva (§18).
- Bangla strings (143) are drafts: a fluent reader should check them.
- Jarif to be told: F3 changed F25 files (the model now uses `HasBulkOfferTerms`, `ShopController` passes the offer
  data, `shop/show` has the real offer form, `ShopBrowseTest` expects it, and the F25 spec was updated).
- ~~F5 must convert agreements (§15) and enforce one order per agreement.~~ **Done by F5** (issue #55): the buyer's
  agreement shows **Review order**, `CheckoutService::reviewAgreement` uses `acceptedForOrder`, and the unique
  `orders.price_offer_id` makes one order per agreement (also after that order is cancelled). The agreement text
  "Price agreed. Ordering is coming in F5." became "Price agreed. Not ordered yet." / "Ordered as Order #N".
