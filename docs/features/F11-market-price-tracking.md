# F11 — Market Price Tracking

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#26](https://github.com/imoooooooon/KrishiBondhu/issues/26) · Sprint 1 ·
SRS row: R11 / F11 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F11 and what F12, F13 and F14 can rely on.
> Update it in the same PR as any change to F11 behaviour.

## 1. What F11 does

Market price contributors record the prices they see at local markets for everything farmers produce (grains,
vegetables, fish, meat, poultry, eggs, milk and oil), per kg, litre or dozen depending on the product. Vegetable and
fish prices are recorded per session of the day (morning, afternoon, evening); every other product has one price per
day. Contributors may add their estimate for tomorrow. They correct their own entries. Anyone
can see, for each item at each market, today's price, yesterday's price and tomorrow's estimate. Every entry is kept,
so price history is never lost.

| Slice | What | Routes | Status |
| --- | --- | --- | --- |
| 1 | Markets and price tables, recording and listing own prices | `contributor.prices.index/create/store` | Built |
| 2 | Sessions of the day, tomorrow's estimate, all farm products with their units | same routes | Built |
| 3 | Public page: today, yesterday, change, tomorrow's estimate, last update, filters, recent entries | `market-prices.index` | Built |
| 4 | Correct (logged) or withdraw (kept, hidden) own entries within 7 days; dashboard card | `contributor.prices.edit/update/destroy` (destroy is new) | Built |
| Addition (issue #71) | **Special products** (unusual products seen at a market, breaking news for 3 days) and the landing page "আজ বাজারে" slider built from F11 prices: see §8 | `contributor.special-products.*`, `special-products.show/photo`; `home` | Built |

Not F11: comparison across markets (F13, `market-prices.compare`, built on 2026-12-08: see
[F13-market-price-comparison.md](F13-market-price-comparison.md)), trends and charts over a time period (F14,
`market-prices.trends`, built on 2026-12-18: see [F14-market-price-trends.md](F14-market-price-trends.md)), maps, coordinates and distance (F12, `markets.*`, built on 2026-12-05: see
[F12-market-location-distance.md](F12-market-location-distance.md)), and market administration
(`admin.markets.*`). The admin routes stay on `PlannedController`. The "which market pays the most after
transport" calculation is F13's, not part of F11.

## 2. Decisions (agreed with Jarif, 2026-11-14)

| # | Decision | Why |
| --- | --- | --- |
| D1 | A minimal shared `markets` table (name, Bangla name, upazila, district). The initial 8 markets are inserted by the migration, like the roles; Mawa Ghat (issue #71) and 40 markets across all 8 divisions (issue #78, 49 in total) were added by later migrations. | No admin account can exist yet, so `/admin/markets` cannot create markets. F12 adds coordinates in its own migration; admins manage markets later. |
| D2 | Products are a fixed list on `MarketPrice::ITEMS` (code → group and unit) with English and Bangla names. | Free text would split one product into many ("Potato", "potato", "আলু"), breaking the latest price and F13/F14. Adding a product is a code change plus a migration for the CHECK; a test checks the two lists match. |
| D3 | A correction is allowed on your own entry within 7 days, changes only the price and the note, needs a reason, and logs the old values. | The SRS keeps previous entries: no value that was ever public disappears. |
| D11 | **"Delete" = withdraw** (chosen by Jarif): the entry disappears from every page but stays in the database (soft delete) with a required reason; own entries within 7 days only. Withdrawing frees the slot so the right price can be recorded. New route `contributor.prices.destroy`. | Contributors must be able to remove a wrong entry, but the SRS keeps price history, so nothing is erased. |
| D12 | Contributors see their 5 latest entries on the dashboard, with links to correct them (shared `dashboard.blade.php` and `DashboardController`, lines added only, approved by Jarif). | Contributors asked to see and manage their contributions from the dashboard. |
| D4 | Every price is either retail or wholesale. | Mixing them would make the latest price and comparisons misleading. |
| D5 | The public page shows the recent entries for one crop at one market (slice 4). | Makes the kept history visible; charts and time periods stay F14's. |
| D6 | Prices that change during the day have a session: morning, afternoon or evening. | Vegetable and fish prices change during the day, sometimes several times. |
| D7 | A contributor may add an **estimate for tomorrow**, stored with `is_estimate` and session `all_day` (a CHECK ties them). The server sets the date to tomorrow. It is never shown as an actual price. | Users want an idea of tomorrow's price; an estimate from someone at the market is honest, a computed forecast would not be (trends are F14). |
| D8 | **Scope change** (requested by Jarif): F11 tracks **all farm produce**, not only crops: grains and pulses, vegetables, fish, meat (beef, mutton), poultry (broiler, sonali, deshi chicken, duck), eggs, cow milk and edible oil (34 products). Logged in the SRS revision log when F11 lands. | Krishi Bondhu helps farmers with everything they produce, and all of it is sold at the same local markets. |
| D10 | **Only vegetables and fish** have sessions (`MarketPrice::INTRADAY_GROUPS`). Every other product (grains, meat, poultry, eggs, milk, oil) has **one price per day**, stored with session `all_day`; a session sent for them is ignored. The database CHECK encodes the rule per product. The unique key is contributor + market + product + type + day + session + kind, so a whole-day actual price and the estimate for the same day stay separate. | Told by Jarif: only vegetable and fish prices change during a day. |
| D9 | Each product has a **fixed unit**: kg, litre (milk, oil) or dozen (eggs). The price column is `unit_price` ("৳ per unit") and the product column `item_code`; the unit is not stored but comes from `MarketPrice::ITEMS`, so a row can never disagree with its product. The select box shows "Cow milk (per litre)". | "Price per kg" is wrong for milk, oil and eggs. |

## 3. Business rules (slice 1)

- **Who:** only users with `Role::PRICE_CONTRIBUTOR` have a workspace (others 403, guests to log in, no admin
  bypass). A contributor sees only their own entries.
- **An entry:** market (from the list), product (from the list), retail or wholesale, price per unit, price date,
  optional note (up to 200 characters). The contributor and version are set by the server, never by the form.
- **Price:** a plain decimal with at most 2 decimals, more than ৳0 and at most ৳1,00,000 per unit. Bangla digits are
  converted; commas, ৳, signs and `1e3` are rejected, not stripped. Stored as DECIMAL(8,2) and compared with brick/math.
- **Date and session (actual price):** today or up to 365 days back, on the Bangladesh calendar (Asia/Dhaka). Vegetables
  and fish also need morning, afternoon or evening; other products are whole-day prices. Bangla digits are accepted.
- **Estimate:** always for tomorrow with session "all_day"; any date or session the form sends is ignored.
- **History:** a new price is always a new row. There is no delete route; markets and contributors with prices cannot
  be deleted (restrict foreign keys).
- **One entry per contributor + market + product + type + day + session + kind** (unique key): several a day for
  vegetables and fish, one a day for everything else. Sending the same form again
  (same price) adds nothing and says so. A different price for the same session is refused with "correct that entry
  instead". Another contributor may record the same item at the same market and time. One estimate per item for
  tomorrow, and tomorrow's actual prices are separate rows next to it.
- **Rate limit:** 20 new prices per minute per account.

## 3b. Corrections and withdrawals (slice 4)

- Only the entry's own contributor, and only within **7 days** of recording it (`MarketPrice::CORRECTION_DAYS`).
  Another contributor gets 404; non-contributors 403; after 7 days 403 with "part of the price history, record a new
  price instead"; "My market prices" then shows "Locked (history)".
- **Correct:** price and/or note only, with a required reason (5–200 characters). The values being replaced go into
  `market_price_revisions` (old price, old note, reason, who, when) in the same transaction. A correction that changes
  nothing is refused. Corrected prices are labelled "Corrected", and the correction page lists the earlier values.
- **Withdraw:** explicit confirmation and a reason. Sets `deleted_at` and `withdrawal_reason` (a CHECK keeps them
  together); the row is never erased, and a corrected price cannot be hard-deleted (restrict FK from revisions).
  A stored generated column `active_key` (1 or NULL) in the unique key frees the slot after a withdrawal.
- Both send the page's `version`; a stale tab gets a 409 page, and nothing changes. 30 per minute per account.

## 3a. Public price page rules (slice 3)

- Anyone can read `/market-prices`; contributors' names and phone numbers are never shown.
- **One row per market + product + price type** that has at least one actual price. Retail and wholesale are separate.
- **Latest price:** the latest `price_date`, then the latest session (evening, afternoon, morning), then the latest
  entry (`id`). When two contributors report the same time, the most recent entry wins.
- **Today** is the latest price only if it is dated today (Bangladesh calendar); otherwise "No price yet today", and
  "Last updated" shows the older date, so an old price is never presented as today's.
- **Yesterday** is yesterday's latest actual price. **Change** = today − yesterday, exact (brick/math), with the
  percentage rounded half up to one decimal, a sign and an icon (never colour alone).
- **Tomorrow (estimate)** is the latest estimate for tomorrow, labelled "Estimate, not a guarantee". Estimates never
  count as today's or yesterday's price, and an estimate alone does not create a row.
- Filters (GET, shareable): product group, product, market, retail or wholesale. Invalid values return to the page
  with an error. Choosing a product and a market adds its **10 most recent entries** (both types and estimates), so the
  kept history is visible. Charts and time periods are F14; comparing markets is F13.
- Three database queries for the whole board (MySQL 8 `ROW_NUMBER()`), whatever the number of rows.

## 4. Database

- `markets`: `name` (120), `name_bn` (120), `upazila` (80), `district` (60); unique (`name`, `district`).
- `market_prices`: `market_id` and `contributor_id` (restrict FKs), `item_code` (product), `price_type`,
  `unit_price` DECIMAL(8,2), `price_date` DATE, `price_session`, `is_estimate`, `note`, `version`, timestamps.
  CHECK constraints for item, type, session, estimate ↔ "all_day", price range and version. Unique key
  `market_prices_one_per_session_and_kind_unique`; indexes for the latest price per market + item + type and for "My prices".
  The session and estimate columns came in a forward-only migration, and a third one renamed `crop_code` →
  `item_code` and `price_per_kg` → `unit_price`, widened the product list and added the per-product session rule.

## 5. Code map

| Layer | Files |
| --- | --- |
| Migrations | `2026_11_14_400000_create_markets_table.php`, `2026_11_14_400001_create_market_prices_table.php`, `2026_11_14_400002_add_sessions_estimates_and_fish_to_market_prices.php`, `2026_11_14_400003_generalise_market_price_products_and_sessions.php`, `2026_11_14_400004_add_corrections_and_withdrawal_to_market_prices.php` |
| Models / factories | `Market`, `MarketPrice`, `MarketPriceRevision`; `MarketFactory`, `MarketPriceFactory` |
| Policy | `MarketPricePolicy` (create; update and delete for own entries within 7 days) |
| Validation | `app/Http/Requests/MarketPrices/` (`Store…`, `Update…`, `Withdraw…`, `SearchMarketPricesRequest`) |
| Business rules | `app/Services/MarketPriceService.php` (one entry per session, resent forms, the public board, recent entries) |
| Controllers | `Contributor\MarketPriceController` (workspace), `MarketPriceController` (public page); `MarketPriceConflictException` (409); dashboard card via `DashboardController` |
| Views | `resources/views/contributor/prices/`, `resources/views/market-prices/` (shared `.table` styles; no feature CSS needed) |
| Tests | `tests/Feature/MarketPrices/` |

## 6. For F12, F13 and F14

- Read prices from `market_prices` only; never write them. Group by market + item + **price type**: retail and
  wholesale must not be mixed. **Leave out estimates** (`is_estimate = false`) unless the page is about estimates.
- Always show the unit with a price (`$price->unitLabel()`): eggs are per dozen, milk and oil per litre.
- The latest actual price for a market + item + type is the row with the latest `price_date`, then the latest session
  (evening, afternoon, morning), then the highest `id`.
- F12 adds coordinates to `markets` with its own migration; do not rename the existing columns. (Done on 2026-12-05:
  `latitude`/`longitude`. F12 also added `MarketPriceService::groupsByMarket()`, read-only: the product groups with
  actual prices at each market in the last 30 days.)

## 7. Implementation record

- **Slice 1** (2026-11-14, branch `jarif/f11-market-price-tracking`): built with Claude Code at Jarif's request (see
  [ai-usage.md](../ai-usage.md)). 35 feature tests on the MySQL test database. Bangla strings in `lang/bn.json` are
  drafts and should be checked by a fluent reader.
- **Slice 2** (2026-11-14, same branch): sessions, tomorrow's estimate and fish, after Jarif described how prices
  change during the day. A forward-only migration; its `down()` was tested by rolling back and migrating again.
  Then, at Jarif's request, all farm produce with kg / litre / dozen units (a third forward-only migration, also
  rolled back and re-applied to test `down()`), and the rule that only vegetables and fish have sessions (D10).
  Two things went wrong and were fixed: rolling back the session migration failed because a fish price existed
  (its `down()` restores the crop-only list); MySQL refused the whole statement, so nothing changed, and the
  limitation is now written on both `down()` methods. A test also caught a real bug: the duplicate check ignored
  "estimate", so an actual whole-day price was refused because of the estimate for the same day. 48 F11 tests.
- **Slice 3** (2026-11-14, same branch): the public price page, built before corrections at Jarif's request so prices
  are visible. 15 more tests (63 F11 tests).
- **Slice 4** (2026-11-14, same branch): corrections with a revision log, withdraw instead of delete (D11, Jarif's
  choice), and the dashboard card (D12). A forward-only migration, rolled back and re-applied to test `down()`.
  11 more tests (74 F11 tests).
- **Manual checks** (2026-11-14): Jarif checked the contributor pages, the dashboard card, corrections, withdrawals
  and the public page in light and dark, English and Bangla, and at phone width: all working.

## 8. Special products and "আজ বাজারে" (issue #71, 2026-12-06)

An addition to F11 that Jarif asked for, so visitors see what is new and surprising at the markets (and so the faculty
demo can show "hot" market news). Issue [#71](https://github.com/imoooooooon/KrishiBondhu/issues/71), Sprint 3.

### 8.1 Decisions (agreed with Jarif)

| # | Decision | Why |
| --- | --- | --- |
| S1 | A **special product** is something unusual a market price contributor saw at a market (a 30 kg hilsa at Mawa Ghat, camel meat at ৳5,000 a kg): a headline they write (Bangla or English), what it is, the price per unit (kg, piece, litre or dozen), the market, the day, an optional story and an **optional photo**. It may be linked to an F11 product, so its page shows the usual price there. | Jarif: real market news, from the database, not invented. |
| S2 | It is **breaking news for 3 days**, counting the day it was seen (today and the 2 days before), then keeps its own page without the badge. | Jarif chose 3 days. |
| S3 | Only market price contributors record them, seen **today or yesterday** (Dhaka), at most **10 a day** each; correct or withdraw for **7 days**, like prices. The market and day cannot be corrected (withdraw and record again). | Same trust rules as F11 prices; news must be fresh. |
| S4 | Up to **৳10 crore** per unit (exact DECIMAL(12,2)). | A famous Eid bull sold per piece costs tens of lakhs. |
| S5 | The contributor's name is never shown publicly. | As for F11 prices. |
| S6 | **Mawa Ghat** (মাওয়া ঘাট, Louhajang, Munshiganj, 23.477900, 90.253710, checked on OpenStreetMap) added as a 9th market. | Jarif: the hilsa ghat on the Padma. |
| S7 | The landing page opens with a **"আজ বাজারে" (Today in the markets) slider**: breaking special products first, then today's highlights built from real data (§8.3). With no data it is hidden and the page is unchanged. | Jarif asked for a fun, real-data news slider instead of a feature slider. |
| S8 | **No stock photos.** A slide or card without a contributor's photo shows a tinted placeholder with an icon. Autoplay moves every 6 seconds through the slides **once** and stops; Pause/Play, arrows, dots, keys and swipe; off for reduced motion and low-data mode; works without JavaScript (scroll-snap). | Design system §6 and §7 (no stock images, no looping animation). |
| S9 | Breaking special products are also shown on the market prices page (only the chosen market's when filtered), the crop marketplace, and each market's page (last 30 days); contributors reach theirs from the dashboard and My market prices. | Jarif: shown to all users where they look at markets. |

### 8.2 Rules

- Price: a plain number, more than 0 and at most 100,000,000, at most 2 decimals; Bangla digits accepted; compared
  exactly (brick/math). Headline 5–80 characters, product 2–60, story up to 300.
- Same form sent twice (`submission_token`) records one special product; a resent form does not count towards the
  daily limit. 10 forms a minute per account.
- Corrections lock the row and compare `version`: a change from an old tab is refused with a 409 page. Saving without
  a change is refused.
- Photo: JPG or PNG up to 5 MB and 6000 px a side, re-encoded by F1's `CropListingPhotoService` (metadata removed),
  stored privately in `special-product-photos/`, sent by `special-products.photo` (`no-store`). A new photo replaces
  the old one after the save commits; a failed or stale save deletes its own upload.
- Withdraw: soft delete with a reason (CHECK), kept in the database; the page, photo and every card disappear.
- The usual price on its page: the latest **actual retail** F11 price of the linked product at that market in the last
  30 days.

### 8.3 "আজ বাজারে" highlights (`HomeHighlightsService`)

Only today's (Dhaka) **actual retail** prices count; estimates and withdrawn entries never count as prices. Each item
appears only when its data exists, and links to the page behind it.

| Item | Rule | Link |
| --- | --- | --- |
| King | Highest price **per kg** today (litres and dozens are not compared with kg) | That product at that market |
| Cheapest | The product priced at the most markets today (at least 2; a tie goes to the first in the product list) and its cheapest market | That product at every market |
| Biggest change | Largest rise or fall since yesterday at the same market, at least **5%** (the same exact change as the price page) | That product at that market |
| Tomorrow's guess | The latest retail estimate for tomorrow, badged "Tomorrow's estimate" | That product at that market |
| Crop lots | Lots published today on the marketplace, otherwise all lots for sale | `marketplace.index` |
| Farm jobs | Open jobs whose work date has not passed | `jobs.index` |

### 8.4 Database

| Change | Detail |
| --- | --- |
| Migration `2026_12_06_400000_add_mawa_ghat_to_markets` | Inserts Mawa Ghat with its coordinates (skipped if it exists). `down()` fails on purpose once prices or special products use it. |
| Migration `2026_12_06_400001_create_special_products_table` | `market_id`, `contributor_id` (restrict FKs), `title` (80), `product_name` (60), `item_code` (nullable), `unit_price` DECIMAL(12,2), `unit`, `seen_on` DATE, `story` (300), photo paths and size, `submission_token` (unique UUID), `version`, `withdrawal_reason`, `deleted_at`, timestamps. CHECKs: price range, unit list, photo paths both or neither, withdrawn needs a reason. Indexes: (`seen_on`, `deleted_at`), (`contributor_id`, `created_at`). |

### 8.5 Code map

| Layer | Files |
| --- | --- |
| Model / factory | `SpecialProduct` (`breaking`, `seenWithin`, `atMarket` scopes; constants for every limit), `SpecialProductFactory` |
| Policy | `SpecialProductPolicy` |
| Validation | `app/Http/Requests/SpecialProducts/` (`Store…`, `Update…`, `Withdraw…`) |
| Business rules | `SpecialProductService` (record, correct, withdraw, photos), `HomeHighlightsService`, `MarketPriceService::todaysPrices()` |
| Controllers | `Contributor\SpecialProductController`, `SpecialProductController` (page, photo), `HomeController`; `SpecialProductConflictException` (409); one line each in `MarketPriceController`, `MarketLocationController`, `MarketplaceController` |
| Views | `resources/views/contributor/special-products/`, `resources/views/special-products/` (`show`, `_cards`, `_breaking-strip`, `_news-slider`); includes in `home`, `market-prices/index`, `marketplace/index`, `markets/show`, `dashboard` |
| Browser | `public/css/special-products.css`, `public/css/home-news.css`, `public/js/home-news.js` |
| Tests | `tests/Feature/SpecialProducts/` (55 tests) |

### 8.6 Implementation record

- **Slice 1** (2026-12-06, commit `32bdeab`, branch `jarif/home-breaking-news`): Mawa Ghat, special products, the
  contributor and public pages, the market pages and the dashboard link. Built with Claude Code at Jarif's request
  (see [ai-usage.md](../ai-usage.md)). The F11 and F12 tests that counted 8 markets now count 9.
- **Slice 2** (2026-12-06, commit `890e387`): the "আজ বাজারে" slider with the highlights, and the marketplace strip.
  Jarif asked for the highlights to slide with the breaking news after first testing the slider without them.
- **Slice 3** (2026-12-06): this section, [IA.md](../IA.md), [srs.md](../srs.md), the F12 spec,
  [ai-usage.md](../ai-usage.md) and [demo-assets.md](../demo-assets.md).
- **Manual checks** (2026-12-06): Jarif checked the contributor pages, the public page, the market pages, the
  marketplace, the dashboard and the slider locally: all working.

