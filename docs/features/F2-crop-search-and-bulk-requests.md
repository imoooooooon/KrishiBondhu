# F2 — Crop Search and Bulk Requests

**Krishi Bondhu · BRAC University CSE470 · Group 8 · Emon · Sprint 2 · 3 December 2026**

Repository destination `docs/features/F2-crop-search-and-bulk-requests.md`. Claude Code handoff in §22. Demo accounts and a two-browser walkthrough in §§19–20.

## 1. What a successful demo looks like

Tania searches for potatoes in Bogura at up to ৳45/kg and asks to see farmer-sorted lots. She opens a matching F1 listing. She also needs 500 kg delivered to an agreed area. She posts a request. Karim and Salma sign in separately and offer to fill the whole request. Tania compares their unit prices, delivery arrangements and availability, selects one, then reloads the page. The same offer is still selected. Each farmer can see the outcome of their own bid. These are the two assessed parts of R2: filtering existing supply and matching a buyer's demand to a farmer's offer.

**Baseline.** Emon's 3 December staging handoff reports F1 complete in PR #14, F6 complete in #16/#17, F11 complete, F25 partial, 468 passing suite tests, and manual AWS deployment from main. Those are reported baseline results. Record the current checkout and fresh test results during implementation. Jarif's sprint plan is a proposal. It places F2 and F8 with Emon by **5 December 2026**. This file specifies F2.

## 2. Delivery constraints

Build inside Laravel 13, PHP 8.4, Blade, plain JS, MySQL 8.4 and the existing design system. Use Eloquent/query builder and the current session login. Keep feature logic small enough for Emon to explain in the viva. Search needs no extra package or infrastructure. Course approval applies to packages implementing assessed functionality.

Follow the Task issue → Sprint 2 milestone → updated staging → `emon/f2-crop-search-and-bulk-requests` → PR to staging workflow. After synchronizing staging, verify the local DB, run `composer install` when the lock changed, then `php artisan migrate`. Use a separate test DB. Existing installations contain real and demo data. Ship additive migrations. Coordinate shared files before editing. Mehrab handles deployment after a team release.

## 3. Decisions that define Sprint 2

| Decision | Proposed implementation and reason |
| --- | --- |
| Buying permissions | Any authenticated account can act as buyer, following the IA's general buying rule. “Buyer” on F2 routes denotes the requester. A farmer may buy and may bid on another person's request. Update the IA access column to remove ambiguity. |
| Marketplace | Public GET search on the existing storefront. All filters compose with AND. Keep the current F1 cards, detail pages and visibility checks. |
| Area and crop | Search the farmer's approximate public area and crop name by literal text. This works with today's records, including varieties. No coordinates, catalog duplication or dependency on Jarif finishing F12. |
| Quality | Add one farmer-declared sorting category: Sorted, Mixed lot, or Not specified. Keep condition/quality prose. This is a narrow, explainable quality attribute. It makes no claim about certification or freshness. |
| Price | Min/max are BDT per selected unit. Require a unit when either price bound is present. A piece has no reliable kg equivalent. |
| Request | One crop, one positive quantity and one unit, one area, one requested delivery arrangement, one needed-by date. No universal minimum lot size across kg, tonnes and pieces. |
| Farmer offer | One final, full-quantity offer per farmer per request. Link one owned published F1 lot so F5 has a concrete stock reference. This deliberately excludes unlisted supply and combining multiple lots in Sprint 2. |
| Selection | One winner. The buyer selects explicitly. Farmers see only their own offer. Keep an immutable record of the agreed terms. |
| Discovery | One request index with owner, farmer-board and own-bid views. Show results in the request and list pages. No dependency on notifications. |

## 4. Core versus later work

**Core for 5 December:** working no-JS marketplace search with all three R2 filters, legacy-safe quality data, buyer post/list/detail/close, farmer board and submission, buyer comparison and selection, protected participant outcomes, permanent selection terms, bilingual views, demo fixtures and meaningful tests.

**Later options:** structured district/upazila IDs after agreement with Jarif, F11 catalog suggestions, split suppliers, revised/withdrawn bids, richer sorting, notifications and analytics. None is needed to demonstrate the two R2 journeys. If time runs short, report the missing core behaviors as partial in the sprint report.

| Neighbor | Contract |
| --- | --- |
| F1 | F2 reads published non-removed lots, extends the marketplace search and adds one editable quality attribute to F1. F1 still owns photos, publication, soft removal, listing versions and offered quantity. |
| F11/F12 | F11 price observations and eight seeded markets do not define every farmer's crop or area. F12 owns market locations and distances. Pass no area string off as a verified market or distance. |
| F3/F25 | A Bid responds to a buyer's request. F3's PriceOffer responds to a seller's listing and supports negotiation. F25 supplies has a separate product model, shop and private floor. No bid query, response, validation error or demo includes a seller's private minimum. |
| F5 | F5 can later convert a selected F2 offer to an order. It owns reservation, stock checks, cancellation and order creation. |
| F4/F26 | Delivery calculation, fees, tax if applicable, payment and receipts belong downstream. F2 records the agreed arrangement. |

## 5. Access and disclosure

| Operation | Who can perform it | What they see |
| --- | --- | --- |
| Browse or filter crops | Anyone | Published F1 listing fields and safe cover photo |
| Post a request, view My requests | Signed-in user | Own demand and status |
| Browse available requests | Farmer role | Open, unexpired demand from other users, approximate area and requested terms |
| See request after terminal state | Buyer owner or a farmer who bid | Owner sees comparison and decision. Each farmer sees request terms and their own outcome only. |
| Submit bid | Farmer, different account from buyer | Own eligible lots and own bid |
| See/accept competitors' bids | Request owner only | Offer reference, terms and currently public listing link where available |
| Close without selecting | Request owner only | Confirmation and result |

Use a request-local offer label such as “Offer #42” (actual bid ID) for comparison. Show the selected bidder the same reference. The buyer can recognize the offer and its source lot without revealing the farmer's login phone or email. Keep the same identity policy after selection. Exclude private contacts from hidden markup, data attributes, dumps and logs. Direct access to another owner's restricted item gives 404, wrong role for a general farmer action gives 403, guest private routes redirect to login. An admin role alone gets no F2 override.

## 6. Route and navigation contract

All routes below already have names in `routes/modules/marketplace.php`. F1 serves the first two. Replace the bulk placeholders and apply auth to the bulk group. Preserve exact method, name and parameters. No new routes required.

| Method | URI | Route name | Response |
| --- | --- | --- | --- |
| GET | /marketplace | marketplace.index | Search form and results |
| GET | /marketplace/crops/{listing} | marketplace.show | F1 detail, current publication check |
| GET | /bulk-requests | bulk-requests.index | Scoped requests list |
| GET | /bulk-requests/create | bulk-requests.create | Buyer form |
| POST | /bulk-requests | bulk-requests.store | Save and redirect to detail |
| GET | /bulk-requests/{bulkRequest} | bulk-requests.show | Role-specific detail and actions |
| PATCH | /bulk-requests/{bulkRequest}/close | bulk-requests.close | Owner closes request |
| POST | /bulk-requests/{bulkRequest}/bids | bulk-requests.bids.store | Farmer submits offer |
| POST | /bulk-requests/{bulkRequest}/bids/{bid}/accept | bulk-requests.bids.accept | Owner selects this nested bid |

Use `route()` links, static create before parameter matching, CSRF on writes and method spoofing for PATCH. Protect writes with the repo's per-account throttles. From the marketplace, give “Bulk requests” and “Post a bulk request” visible destinations. The latter takes guests through normal sign-in. Provide a dashboard link using the current shared card pattern. F1 listing detail retains its existing Add to cart and Make an offer destinations. Update only F2's search placeholder and its JS interception. Use the established Planned badge for still-planned connections. A public route existing does not authorize a private request.

## 7. Lifecycle and outcome rules

| Starting point | Action | Next state and effect |
| --- | --- | --- |
| New | Valid buyer submission | Open, accepts bids through needed-by date inclusive in Asia/Dhaka |
| Open | Farmer submits | Request remains open, owner sees one additional bid |
| Open | Owner closes with confirmation | Closed, no winner, no further bids |
| Open | Owner confirms a current eligible bid | Awarded, exactly one immutable award |
| Open, deadline elapsed | Local day changes | Effectively expired, visible to participants, no new writes |
| Closed/expired/awarded | Late bid or competing decision | Existing result preserved, readable conflict |

Persist open/closed/awarded. Derive expired when stored open and `needed_by < today`. Apply the same boundary in SQL lists, views, and locked writes. A scheduler is unnecessary. Terminal states have priority over expiry. Show “Selected” for the winning bid, “Another offer selected” to other bidders, “Closed without selection” or “Expired” as applicable. Derive bid outcomes from the request and award instead of updating every losing bid. No edit, reopen or withdrawal route in core. Tell users their offers are final before they submit.

## 8. Screen architecture

**Marketplace.** Keep the existing H1 and F1 cover cards. Place a GET form above the results with Crop name, Area, Quality, Unit, Minimum price and Maximum price. The unit label remains visible next to every price. Provide Apply filters and Clear filters. Preserve valid values, display active filters and a result count if already available from pagination. Clearing an individual filter resets the page. With zero matches show the active criteria, a clear-filters link and the bulk request entry point. Unknown filters must never expand visibility.

**Requests index.** Default to My requests for buyers and Open requests for farmers. Dual-role users see all relevant tabs. Use `?view=mine|open|my-bids`. “Mine” always means buyer-owned. “Open” is the farmer opportunity board excluding self. “My bids” includes terminal outcomes. Use counts only where authorized. A new farmer with no published lot can browse, with a link to F1 creation when ready to bid.

**New request.** One narrow form grouped into Crop and quantity, Delivery, and optional preferences. Explain who can read the request. Show the unit next to optional budget. Use “Post request.” After saving, redirect to a detail page showing request reference, date, quantity, area and Open status.

**Detail for buyer.** Show request summary, bids received and a comparison list. Each offer shows unit price, full quantity with unit, crop subtotal, delivery method, availability date, and farmer note. A final confirmation region names the offer, quantity and unit price. Use an owner-only GET detail query such as `?confirm_bid=42` to render the POST button. Validate the nested bid again on submission. Close uses its own confirmation. An empty list says “No offers yet.” Outcome and agreed terms remain visible after a reload.

**Detail for farmer.** Show requested terms and either a bid form, their submitted offer, or a concrete reason they cannot bid. Use a dropdown of their eligible lots, a price-per-requested-unit field, available date and optional note. Repeat locked quantity and delivery on screen. State that selection does not reserve stock. On completion show “Offer submitted” with reference. Another farmer's bid must not appear in the HTML.

**Mobile.** Stack bid comparisons as labelled cards in identical field order. Show price, quantity and delivery before notes. Avoid horizontal comparison tables that hide the selection action. On a desktop use the existing layout/grid components. Preserve the back link to the relevant list view.

## 9. Inputs and validation

All proposed lengths are limits for this feature. Match existing database precision and translation patterns.

| Input | Server contract |
| --- | --- |
| Search `q`, `area` | Optional trimmed Unicode text, max 100/120 chars. Literal substring match on crop_name/public_area respectively. Escape backslash, percent and underscore with repo conventions and bind parameters. |
| Search `quality`, `unit` | Optional exact allowlisted code. Empty means all. “Not specified” selects only ungraded lots. |
| Search `min_price`, `max_price` | Inclusive 0–1,000,000 BDT, ≤2 fractional digits. Either bound requires a unit. min ≤ max. Use exact decimal strings. On invalid GET render inline errors and no misleading results. |
| Request crop, quantity, unit | Crop text 2–100 chars. Positive quantity ≤1,000,000, scale ≤3, integral for piece. Reuse F1 units. |
| Wanted quality | Optional structured preference `sorted` or `mixed`, null means any. Reuse listing labels. Additional requirements can go in notes. |
| Delivery | One F1 delivery method, approximate area 2–120 chars, needed-by DATE today or later in Dhaka. Date is also the bidding cutoff. Render timezone and inclusive boundary. |
| Budget and notes | Optional target BDT per chosen unit, positive ≤1,000,000, scale ≤2. Clearly label “Target price” and allow bids above it. Public-to-eligible-farmers notes ≤500 chars. |
| Bid | One eligible listing ID, positive price ≤1,000,000 to 2 decimal places, available date between today and needed-by inclusive, optional note ≤500 chars. Quantity, unit and delivery come from request on server. |
| Technical fields | UUID submission token on request/bid creates, current request version on close/accept. Untrusted owner IDs, bidder IDs, winning flags and client totals never enter model writes. |

Normalize Bangla digits server-side using the implemented F1 input convention, preserve decimal strings and reject exponent notation or excessive precision. Store UTC timestamps and local business DATE fields. Validate real calendar dates.

**Eligibility.** Require owner, publication, non-removal, matching unit, sufficient remaining offered quantity, supported requested delivery method, and requested structured quality when given. A crop name may contain a variety or local spelling. Show the listing's actual crop name next to the requested crop on submission and confirmation. Farmer confirms it fulfills the request and buyer chooses with both names visible. Avoid brittle exact-name joins. Prospective availability means earliest supply date, so an earlier availability date passing before selection does not invalidate an otherwise current bid.

## 10. Quality migration and design system

Add `crop_listings.quality_grade VARCHAR(16) NOT NULL DEFAULT 'unspecified'`. Codes are `sorted` (farmer sorted this lot for uniformity), `mixed` (mixed sizes/condition), and `unspecified`. Add the MySQL allowlist CHECK. “Sorted” describes handling, never certified quality. Preserve `quality_description` and its “Described by the farmer” attribution. Existing listings become unspecified without inferring grades from prose. No required manual reclassification.

Extend F1 create/edit with the shared select. Default new records to unspecified. An older form omitting this field on edit retains the current grade. Add the label to marketplace cards/detail where it aids comparison. Reject unknown codes. All grade edits use F1's existing listing version checks. Confirm old F1 create/edit tests and existing seeded rows still work after migration.

Use the layout, semantic tokens, fields, select, media-card, chips, price, alerts, list rows, badges and buttons from the checked-out design system. Read component APIs. Keep shared typography, dark mode and touch targets. All controls have labels and keyboard focus. Group related controls, link validation summaries to fields, make errors and success visible without JS. Render English keys through translations and use Bangla helpers. Suggested copy for fluent review: “Bulk requests” / “পাইকারি চাহিদা”, “Price per kg” / “প্রতি কেজির দাম”, “Select this offer” / “এই প্রস্তাবটি বেছে নিন”. Keep user-written crop and area text in its original language.

## 11. MVC implementation map

| Responsibility | Proposed home and interface |
| --- | --- |
| Search | Existing MarketplaceController@index receives SearchCropsRequest with filters(). Compose CropListing::published() with a search scope, cover eager loading, original ordering and pagination. Borrow literal matching conventions from AgriculturalProduct::scopeSearch(). |
| Request workflow | BulkRequestController@index/create/store/show/close, BulkRequestPolicy and the BulkRequest model own page selection, access and relationships. |
| Bid workflow | BulkRequestBidController@store/accept, scoped Bid model and request validation under app/Http/Requests/BulkRequests/. |
| Transactions | BulkRequestService::post(buyer, validated), submitBid(farmer, request, validated), close(buyer, request, expectedVersion), accept(buyer, request, bid, expectedVersion). Return persisted result or typed conflict. |
| Views | Existing marketplace/index and F1 form partial, resources/views/bulk-requests/{index,create,show} and comparison/form partials. Feature-specific JS/CSS only if needed. |
| Later F5 reader | Read awarded terms through BulkRequest::award and its bid/listing keys. Only authorized server code passes these to order conversion. |

Controllers authorize and coordinate. Views render prepared data. Services own invariants. Keep the row/ownership predicates reusable between the farmer's lot picker and locked bid validation.

## 12. MySQL contract and deployment

Use additive, forward-safe migrations against populated staging/main schemas. Check for existing tables/columns and teammate changes in source before naming migrations. New required data on F1 has a safe default in §10. All new workflow tables start empty. Index foreign keys and use InnoDB, utf8mb4, UTC timestamps and restricted hard deletion for identity/history references.

| Table | Columns and constraints |
| --- | --- |
| bulk_requests | BIGINT PK id, buyer_id FK users, crop_name VARCHAR(100), quantity DECIMAL(12,3), unit_code VARCHAR(10), wanted_grade VARCHAR(16) nullable, target_price DECIMAL(10,2) nullable, public_area VARCHAR(120), delivery_method VARCHAR(24), needed_by DATE, notes VARCHAR(500) nullable, status VARCHAR(12) default open, closed_at nullable, version unsigned INT default 1, submission_token CHAR(36), timestamps. UNIQUE(buyer_id,submission_token). |
| bids | BIGINT PK id, bulk_request_id FK, farmer_id FK users, crop_listing_id FK, listing_version unsigned INT, offered_crop_name VARCHAR(100), unit_price DECIMAL(10,2), available_on DATE, note VARCHAR(500) nullable, submission_token CHAR(36), timestamps. UNIQUE(bulk_request_id,farmer_id), UNIQUE(farmer_id,submission_token), UNIQUE(bulk_request_id,id) for the award FK. Terms are final after submission. |
| bulk_request_awards | bulk_request_id PK/FK, bid_id unique, composite FK (bulk_request_id,bid_id) → bids(bulk_request_id,id), crop_name VARCHAR(100) copied from offered lot, quantity DECIMAL(12,3), unit_code VARCHAR(10), agreed_unit_price DECIMAL(10,2), delivery_method VARCHAR(24), delivery_area VARCHAR(120), available_on DATE, selected_at UTC. One immutable row per request. |

All columns required except explicitly nullable values. Models may use a dedicated award primary key mapping for bulk_request_id. FK types must match current parent keys. Enforce supported unit/status/grade/delivery codes, decimal bounds, integer pieces and positive versions using MySQL CHECKs consistent with Form Requests. Foreign keys and service logic ensure a bid belongs to the request being awarded. Current date, ownership and listing availability are service checks.

The immutable award duplicates selected terms **deliberately** so later order conversion reads exactly what the buyer accepted. Authoritative buyer, farmer and listing IDs resolve via the immutable request and bid. F5 can create at most one order per award using a unique source reference and must recheck actual availability then. No F2 migration modifies stock or order/payment tables.

## 13. Writes, concurrency and duplicate submissions

1. **Post request.** Authenticate, authorize and validate. Assign buyer from session. In a transaction insert the open request with version 1. A retry with the same buyer/token and equivalent validated terms returns its original result. Reusing the token with changed terms returns a conflict. Handle the specific unique-key race. Redirect to detail.
2. **Submit bid.** Lock the request first with `lockForUpdate()`. Resolve an authorized same-token replay before applying current open-state checks so a network retry can retrieve its original result after closure. For a new submission re-evaluate date, status and self-bidding, lock the selected lot, then check eligibility under lock. Store the observed listing version and crop name. A distinct token for a second bid by the same farmer yields “You already sent an offer.” Increment the request version on a successful new bid so an open buyer comparison reflects that another offer arrived. Farmers need no request version to add bids because request terms are immutable and another farmer bidding does not invalidate their offer.
3. **Select.** In one transaction lock the request, verify buyer ownership, and locate the bid through this request. If already awarded to this bid, return the existing receipt without a second write. Otherwise require open, unexpired and matching request version. Lock the linked lot. Recheck eligibility and offered crop identity. If its version changed, conservatively block selection of that bid and explain that its lot details changed. Display that bid as unavailable when detected. Other eligible bids remain selectable. The optional future bid-revision flow can improve this case. If none remain, buyer can close and repost. Create the award from locked rows, mark request awarded and increment version. Commit both or neither.
4. **Close.** Lock and authorize the request, compare version, verify open/unexpired and require explicit confirmation. Set closed, closed_at, increment version. A competing selection cannot also succeed. No other terminal state may be changed.
5. **Return.** Redirect after successful browser writes. An acknowledgement is shown only after commit. A rejection or stale form returns readable feedback with a fresh comparison link. If a price changes on the lot after selection, the award always retains the selected price.

All F2 operations that need both rows lock request before listing. Use transactions and bounded deadlock retry for database-only work where the repo already does so. Unique award and nested FK constraints independently protect the single-winner rule. Implement F5 conversion in its own sprint, using a new inventory transaction. No waiting DB lock can guarantee crop availability until a future checkout.

**Worked acceptance example.** Tania requests 500 kg. Karim quotes ৳42.50/kg and Salma quotes ৳44/kg. Each supplies all 500 kg. Karim's displayed crop subtotal is ৳21,250.00, exclusive of any future fees. On selection the snapshot reads 500 kg × ৳42.50, Karim's offered crop, the agreed arrangement and area. His F1 quantity is identical before and after. Use exact decimal arithmetic or integer scaled arithmetic with defined display rounding to nearest poisha, half-up, only after multiplication. Reuse a tested formatter and test fractional quantities. Store the exact factors.

## 14. Query design and performance

Start from F1's `published()` scope and normal soft-delete scope for every marketplace query. Apply keyword, area, grade, unit and same-unit inclusive price predicates, then `published_at DESC, id DESC`, 12 per page, `withQueryString()`, cover photo only. Without filters the result and ordering should match F1. A login or owner role never relaxes public visibility here.

| Query | Index or bounded retrieval |
| --- | --- |
| F1 public browse | Existing crop_listings_public_list_index. Literal substring on name/area can require scanning published candidates. Avoid promising indexed substring search. |
| Unit price filter | Evaluate (status, deleted_at, unit_code, price_per_unit) with EXPLAIN on representative data before shipping an extra index. Keep original public ordering. |
| My requests | (buyer_id, created_at, id) ordered newest first |
| Open farmer board | (status, needed_by, id) ordered soonest needed-by first, id as tie-break. Exclude buyer_id = viewer. |
| My bids | (farmer_id, created_at, id), paginate with parent outcome eager loaded |
| Compare offers | Parent-scoped pagination, 12, unit_price ASC then id ASC. Buyer can compare like-for-like because full quantity/unit/arrangement are fixed. Eager load lot and award in bounded queries. |

Use SQL counts or exists only for authorized results. Avoid loading all offers to show a single farmer's status. For large farmer inventories bound the eligible-lot picker (e.g., paginated lookup on the same detail GET with its own query parameter). Keep every eligible lot reachable and preserve detail pagination links. On representative test data compare query counts for 1 and 12 cards, capture execution plans if available and record actual observations.

## 15. Security and integration review

Authorize every route including confirmation GET states. Bind the bid under the displayed request explicitly. Perform owner checks before reporting state/version conflicts. Only the buyer can see the comparison, including receipt details. Return each farmer's own price or outcome, never a competitor price, token, phone, email or private minimum. Use allowlisted inputs, bound SQL, escaped Blade text, session CSRF and the repo's throttles for writes. Scope any OR query under an owner/public visibility condition.

F2 introduces no uploads. Use F1's authorized photo route and existing thumbnails for lot cards. Historical offer and award pages must recheck F1 public visibility before exposing a listing link/photo. After a lot is hidden, show stored offer facts and “Listing unavailable.” Do not reveal private F1 data through an award or new photo endpoint. Require no external service to search, bid or select.

## 16. Failure and recovery

| Situation | User-visible result | Data result |
| --- | --- | --- |
| Bound without unit, inverted range, unknown grade | Keep submitted fields, show a linked error and how to fix it | No unfiltered result presented as a match |
| Empty result vs. zero bids | Clear filters or post request for the first. Share visible request status and return to My requests for the second. | No fabricated entries |
| No eligible lot | Explain required unit/amount/arrangement and link to the farmer's F1 listings | No partial bid |
| Changed/hidden/removed lot before decision | Offer unavailable, compare remaining offers | No award for that bid |
| Another bid arrived or request closed while form was open | 409 with reload link and outcome where authorized | No silent choice on stale terms |
| Copied private URL or mismatched nested bid | Generic 404 | No disclosure or write |
| Uncertain response after submit/select | Return to My bids/My requests, or retry the same operation | One request, bid or receipt |
| Write fails between award and status update | Safe retry message | Transaction rolls back both |
| Expired request | Participant sees expired badge and previous own history. Board excludes it. | No job or dummy close required |

## 17. Acceptance matrix

Use PHPUnit with MySQL 8.4 on the designated test DB. Each row is a proposed check with an observable outcome.

| ID | Given / action | Expected |
| --- | --- | --- |
| T01 | No filters, guest or signed-in owner | Same public F1 results/order, page size and cover behavior. Own unpublished and removed lots excluded. |
| T02 | Crop keyword plus approximate area, quality, unit and both price bounds | Intersection only. Links to page 2 retain filters. Clear filters restores baseline. |
| T03 | Matching English/Bangla names/areas, literal %, underscore, backslash, and unmatched terms | Correct literal results, no wildcard widening or broken query. |
| T04 | Same numeric price in kg, tonne and piece; exact min/max equality | Only selected unit returned; equality included. Missing unit and inverted ranges give useful errors. |
| T05 | Legacy row migrated, old F1 create payload, old edit payload, deliberate new grade edit | Default unspecified; text retained; existing grade survives omitted field; explicit reclassification searchable. |
| T06 | Grade word in prose contradicts structured grade | Grade filter follows structured value; prose remains visible. |
| T07 | Guest, signed-in buyer, farmer-only account, dual-role user | Public search works; private routes require login; all signed-in can request; only farmer can bid. |
| T08 | Zero/negative/too-precise quantities, fractional pieces, invalid dates/price, Bangla digits | Server rejects invalid values, accepts valid normalized digits and decimal boundaries. |
| T09 | Duplicate create token, conflicting reuse, second ordinary bid, self-bid | One record for valid replay; conflicting payload and second fresh bid rejected; self-bid denied. |
| T10 | Farmer substitutes another owner's, removed, hidden, wrong-unit, understocked or wrong-grade lot | No bid inserted. Offered amount must cover the entire request. |
| T11 | Unrelated user opens private detail, bidder opens rival data, buyer submits bid ID from another request | 404 or scoped view as applicable. No leaked values in HTML or persisted changes. |
| T12 | Owner selects a valid higher-priced bid | Owner's choice honored; one immutable award, winner and loser statuses, stock unchanged. Cheapest never auto-selected. |
| T13 | Same selection replay, two different bids selected simultaneously, close races with accept | At most one terminal decision; same-winner retry succeeds without duplicate; other contender gets conflict. |
| T14 | Browser opened before another bid arrived | Stale comparison yields 409; refresh reveals new bid. |
| T15 | Dhaka midnight on day after needed-by; selection/open-board queries | One consistent cutoff across screens and services; owner/bidders retain access. |
| T16 | Lot edited, hidden or reduced before accept; accepted lot edited/removed later | First decision blocked; prior award remains readable with original terms. |
| T17 | Fail DB write after award insertion | No orphan award or awarded-without-award state. |
| T18 | Decimal crop subtotal including fraction of one poisha | Correct displayed rounding; snapshot preserves exact quantity and price. |
| T19 | No JS, Bangla, mobile, keyboard; F3/F5 actions and F25 shop | F2 search/post/bid/compare/select work, old planned actions and shop behave as before. |
| T20 | Local demo seeded twice; user added real test records between runs | Same fixture identities, no duplicates or overwritten manual records; production guard works. |

Sequential conflict tests and genuinely concurrent requests are separate evidence. For T13 use two independent committed DB connections/processes. If tooling blocks it, run the sequential cases and record precisely which parallel case remains unverified. Include F1 regression tests, route-map tests, relevant auth tests and `composer check`. Record the actual suite count after implementation.

## 18. Human review and viva

Have one tester act as a restaurant buyer and a second as a farmer. Ask them to find a lot within a **per-kg** budget and tell you which listings the area filter covers. Then have the buyer choose the more expensive of two offers because its availability is better. Observe whether they can tell who won, whether money moved and whether the lot is still available. Repeat critical paths in Bangla, at 360 px, light/dark, keyboard-only and JS disabled. Record any misunderstood wording and retest.

For the code review, trace an unauthorized bid, a successful award and a duplicate acceptance through middleware, policy, request, service and DB constraints. Check that newly introduced search handlers do not swallow planned F3/F5 actions. Viva questions: Why does the price filter require a unit? How did existing lots acquire a grade? Why must accept lock the request even though bid IDs are unique? Which persisted terms survive a listing edit? How can a farmer view their own losing offer without learning the winner's price?

## 19. Demo fixtures

Extend the existing development-only DemoSeeder after F1 fixtures. Use deterministic fixture identifiers/tokens and repository demo provenance. Run safely twice and skip/report modified fixtures. Preserve existing accounts, photos, prices, crops, cattle and manual records. Use dedicated F2 demo lots with existing licensed local crop assets if current F1 lots cannot demonstrate the exact scenario. No new image download is needed.

| Fixture | Setup |
| --- | --- |
| Search examples | Two published Bogura sorted potato lots, kg, at least 500 kg each; one published mixed kg lot, one tonne lot and one unpublished near-match. Include an unspecified legacy example. Set explicit prices straddling the ৳45 filter. |
| Live walkthrough | Tania owns an open 500 kg sorted potato request. Karim and Salma each own an eligible published lot supporting farmer-arranged delivery. Seed Karim's quote at ৳42.50. Leave Salma's bid available for manual submission at ৳44. |
| Other states | Nasrin (farmer + buyer) owns a separate request and cannot bid on it. Include one closed or already awarded historical example distinct from Tania's open case. |
| Fresh manual path | Leave room for Emon to create a separate request and user. Seed dates relative to initial run and keep that anchor on rerun. If old fixtures expire, create a fresh walkthrough request without rewriting a prior decision. |

Provide exact expected fixture IDs/URLs after seeding. Reuse existing documented local password `password`. Never enable these demo credentials on production through F2. Any fixture removal should target only recorded F2 fixtures with a preview and preserve new bids/manual edits and referenced awards.

## 20. How Emon tests it

1. Sync the correct branch per `docs/workflow.md`, verify local dev DB, apply pending migrations with `php artisan migrate`, then run `php artisan db:seed --class=DemoSeeder` locally and `composer dev`. Report actual base URL/port.
2. As a guest open **Marketplace** at `/marketplace`. Search Potato + Bogura + Sorted + kg + max 45. Verify the tonne, mixed and hidden examples drop out. Clear the unit with the price still present and read the validation error. Try again without JS.
3. Log in as **Tania Rahman, 01700000006**, open **Bulk requests → My requests**. Find the seeded open request and Karim's bid. Also test **Post a bulk request** with a new crop/quantity and inspect the confirmation page.
4. In a separate browser profile log in as **Salma Khatun, 01700000002**. Open **Bulk requests → Open requests**, choose Tania's seeded request and her own corresponding published lot. Offer ৳44/kg. Open **My bids** and confirm only Salma's offer details appear.
5. Return to Tania and reload the comparison. Compare Karim's ৳21,250 crop subtotal with Salma's ৳22,000. Select either after confirmation. Refresh and verify the decision is stable. In each farmer session, verify the correct personal outcome. **Karim Mia, 01700000001** can verify the other bidder's view.
6. Use **Nasrin Akter, 01700000005**, to check dual-role behavior and blocked self-bidding. **Abdul Hamid, 01700000004**, as an uninvolved farmer should no longer see the awarded request on the open board. For an empty-state test, register a fresh account and open My requests.
7. Inspect the chosen listing: quantity is unchanged, and F1/F25 navigation still works. Run focused tests on `krishibondhu_test`, then `composer check`. Record manual and automatic results separately. No signup is required for the seeded demo logins.

## 21. Build sequence and shared files

1. Inspect actual F1/F25 code, existing bulk placeholders, demo seeder, and open overlapping changes. Establish baseline and F12 area contract with Jarif. F2 can proceed independently using public_area.
2. Ship the additive grade migration, edit/create compatibility and functioning marketplace GET filters with tests. This first slice is demoable on legacy data.
3. Add request, bid and award migrations, policies and service tests. Implement buyer posting and farmer submission, then atomic selection/close with a permanent receipt.
4. Connect accessible pages, English/Bangla, demo fixtures and regression checks. Use small explainable commits. Report completed/partial work by the deadline.

Emon's files include `MarketplaceController`, `CropListing`, F1 requests/forms, `resources/views/marketplace/index.blade.php` and `public/js/crop-listings.js`. Coordinate edits to `routes/modules/marketplace.php`, the existing dashboard Blade view, `lang/bn.json`, validation translations, DemoSeeder, and `docs/demo-assets.md`. Use existing components/styles first. Any change to header/layout, `public/css/app.css`, other owners' models or shared dependencies requires the team's usual heads-up. Document route access in `docs/IA.md` §5 and change log, R2 status and revision in `docs/srs.md`, and actual assistance in `docs/ai-usage.md`. Fill §24 only after implementation with commit/PR, deviations, exact checks and remaining work.

## 22. Prompt for Claude Code

~~~text
I am Emon (emon/), implementing Sprint 2 F2/R2 Crop Search and Bulk Requests. Use docs/features/F2-crop-search-and-bulk-requests.md as the specification. I completed F1 and F6. My teammates are working concurrently and main is deployed on AWS.

Read AGENTS.md, CONTRIBUTING.md, docs/workflow.md, docs/IA.md, docs/srs.md, design-system, architecture, demo-assets, AI disclosure and this spec. Inspect current staging, F1/F6 implementation records, MarketplaceController, CropListing and its migrations/forms, F25 SearchShopRequest and search scope, cattle planned-link behavior, the real routes, demo seeders and tests. Follow the Sprint 2 issue/branch workflow, preserve uncommitted work, update safely from staging and run php artisan migrate against the intended local database after pulling. Use additive migrations safe for existing rows. Do not refresh or wipe the development database.

Implement the Sprint 2 core end to end. Replace F1's planned search with real public GET filters. Retain publication checks, cover photos, pagination and unit semantics. Add the explicit farmer-declared quality field with legacy default and preserve existing quality prose. Use the existing bulk-request routes, protected roles, scoped views, one full-lot bid per farmer and a confirmed one-winner selection. Use parent-row locks, versions, idempotency and an immutable F5 handoff. Keep F3 listing negotiation, F5 stock/orders and F25 supply products in their established domains. Honor any already integrated teammate code. Contact/coordinate through the team's normal workflow for shared changes.

Build the actual buyer and farmer frontend in our design system. Test without JavaScript, with keyboard input, at phone width, in English/Bangla and light/dark. Use current DemoSeeder and local demo accounts for reproducible examples, including a real open request I can complete manually in two browsers. Verify existing F1/F25 navigation, local demo idempotency and privacy of competitor bids.

Run focused MySQL tests and composer check. Independently review the diff against the acceptance matrix, especially legacy grade migration, per-unit price filtering, other-owner access, conflicting accepts and snapshot integrity. State exactly which automated, concurrent, browser, Bangla and EXPLAIN checks ran. Explain the transaction and scopes in words I can defend in the viva. Update relevant docs and §24 with actual evidence and honest status.

Finish with a Start here guide containing verified local URLs, login details for buyer and farmer, seed command, fixture IDs, route to the search/board/receipt and a short click-through. Include changed migrations and routes, test results, remaining risks, scope deviations and the PR description for staging. Follow the repository's merge workflow and student confirmation. Release deployment belongs to the team's release process.
~~~

## 23. References

- Emon's staging handoff, `context(1).md`, 3 December 2026, especially §§4, 5, 7 and 8. Source for implementation facts, role conflict, demo accounts and earlier test gaps.
- Jarif's **Krishi Bondhu: remaining features, Sprints 2–4**, 2 December 2026. Proposed allocation and dependencies. Group 8 SRS §4, R2, defines the assessed behavior.
- Repository references for implementation: F1/F6 specs and implementation records, F25 §5, route map, workflow, architecture, design-system, demo-assets, actual Laravel code and migrations.
- Bound queries and transactional locking: [Laravel query builder](https://laravel.com/docs/13.x/queries) and [MySQL InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html).
- Accessible errors and form feedback: [W3C WAI form notifications](https://www.w3.org/WAI/tutorials/forms/notifications/).

## 24. Implementation record

Built by Emon with Claude Code on 3 December 2026, branch `emon/f2-crop-search-and-bulk-requests`, issue #49 (see `docs/ai-usage.md`). This section records what was actually built and checked. Where it differs from the proposals above, this section wins.

### 24.1 What was built

| Area | Files |
| --- | --- |
| Quality grade (§10) | Migration `2026_12_03_100000_add_quality_grade_to_crop_listings`, `CropListing::QUALITY_GRADES`, a Sorting select on the F1 form, a Sorting row in `crop-listings/_facts`, a grade label on marketplace cards |
| Search (§8, §14) | `SearchCropsRequest` (does not redirect on errors), `CropListing::scopeSearch()`, `MarketplaceController@index`, the GET form, active-filter chips and empty states in `marketplace/index.blade.php` |
| Workflow (§7, §11–13) | Migration `2026_12_03_100001_create_bulk_request_tables`, `BulkRequest`, `Bid`, `BulkRequestAward`, `BulkRequestPolicy`, `BulkRequestService` (`post`, `submitBid`, `close`, `accept`), `BulkRequestConflictException` (409 page), `CropListing::scopeEligibleFor()` (shared by the lot picker and the locked checks) |
| Pages (§8) | `BulkRequestController`, `BulkRequestBidController`, Form Requests in `app/Http/Requests/BulkRequests/`, `resources/views/bulk-requests/`, `public/css/bulk-requests.css`, a dashboard card for every account |
| Demo (§19) | `BulkRequestDemoSeeder`, run by `DemoSeeder` |

Routes: the seven planned `bulk-requests.*` routes, same URIs and names, now behind `auth` with `throttle:10,1` (post) and `throttle:30,1` (offer, close, select). No route was added or removed.

### 24.2 Deviations and decisions made while building

| Spec | Built | Why |
| --- | --- | --- |
| §9 needed-by "today or later" | Also at most 365 days ahead (`BulkRequest::MAX_DAYS_AHEAD`) | Catches typing errors such as 2062, like F1's harvest-date floor |
| §14 bounded lot picker for large inventories | All of the farmer's eligible lots in one select | A farmer has few lots; the eligibility filter already keeps the list short |
| §14 index for the unit price filter | No extra index | `EXPLAIN` was not run on representative data, so no index was added without evidence |
| §8 default tab | Farmers without the Buyer role start on Open requests; everyone else on My requests | A farmer who is also a buyer (Nasrin) starts on their own requests |
| §5 identity | Farmers see "by a buyer"; the buyer sees "Offer #N" and the lot link (while public); no names or phone numbers either way, also after selection. Once the award becomes an order, both sides see them there ([F4 spec](F4-delivery-and-cost-calculation.md) D10) | Same identity policy as F1 ("Listed by a farmer") |
| §13 order of checks on a new offer | Replay by token, then own request (403), then open/expired (409), then "already sent" (validation), then the locked lot check | A retry always gets its original answer; a stale page always learns the real state |
| §19 fixture removal with preview | Not built | Optional; fixtures are recognisable by their `f2de0000-…` submission tokens |
| §19 "no new image download" | The seeder copies an F1 demo potato photo already on the computer; only if there is none does it download the same Unsplash photos as the F1 seeder | Works on a fresh database too |
| §8 JavaScript | No new script. The pages reuse `crop-listings.js` (focus the error summary, disable the submit button after one press) | Everything works without JavaScript |

### 24.3 Evidence (what actually ran)

- **Automated:** 77 F2 tests in `tests/Feature/BulkRequests/` on the MySQL 8.4 test database, covering T01–T12, T13 and T14 (sequentially), T15–T18 and T20, plus Bangla rendering and query counts for 1 and 12 cards/offers. `composer check` passes with **545 tests** (468 before F2). The existing F1 tests passed unchanged after the grade migration.
- **Migrations:** applied, rolled back and applied again on the local development database, which already held F1 listings (they became `unspecified`).
- **Manual smoke run** with `curl` against `php artisan serve` and the seeded development database (no JavaScript, 3 December 2026):
  - As a guest, the spec's search (Potato + Bogura + Sorted + kg + up to ৳45) returned exactly the two expected lots. A price without a unit showed the error and no results.
  - Tania's request list, comparison (৳21,250.00 for Karim), receipt, closed and expired pages loaded.
  - Salma sent ৳44 by a plain form post and saw only her own offer. Tania then selected Salma's more expensive offer. After a reload, Tania saw the receipt, Salma saw "selected", and Karim saw "another offer selected" (in Bangla, his saved language) with no trace of Salma's price or lot. Hamid's board no longer listed the request.
  - Nasrin's own request was missing from her board and had no offer form. Tania got 404 for Nasrin's request.
  - The receipt and the marketplace rendered in Bangla. The dashboard, shop, cattle and F1 farmer pages still returned 200.
- **Not run, so not claimed:**
  - a real browser check (phone width, light/dark, keyboard and screen reader, 200 % zoom);
  - truly concurrent requests (T13 with two processes: only the sequential cases ran, and the row locks and unique keys are designed for the parallel case);
  - `EXPLAIN` on large data;
  - the two-tester usability session in §18;
  - review of the Bangla text by a fluent reader.

### 24.4 Setup for teammates

- `php artisan migrate` (adds `quality_grade` to `crop_listings` and the three bulk request tables).
- Demo data (development only, **delete before release**): `php artisan db:seed --class=BulkRequestDemoSeeder`, or `DemoSeeder` for everything. It prints the request URLs. Logins: buyer Tania 01700000006; farmers Karim 01700000001, Salma 01700000002, Hamid 01700000004, Nasrin 01700000005 (farmer and buyer); password `password`.

### 24.5 Later changes by other features

- **F5** (Sprint 3): the buyer's award receipt has **Review order**; the award becomes ONE order (unique
  `orders.bulk_request_award_id`) at its saved quantity, price and delivery, if the lot is still visible, has the
  stock, still offers the agreed delivery and the needed-by date has not passed. The farmer's outcome links to the order.
