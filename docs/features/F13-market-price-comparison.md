# F13 — Market Price Comparison

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#74](https://github.com/imoooooooon/KrishiBondhu/issues/74) ·
Sprint 3 · SRS row: R13 / F13 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F13. Update it in the same PR as any change to F13 behaviour.

## 1. What F13 does

Anyone (signed in or not) chooses one farm product and whether they want to **sell** or **buy**, and sees the
product's latest actual F11 price at every market, side by side: where to sell for the most, or buy for the least.
Each market shows how far its price is from the best one.

With their location (typed, pinned on the map or the browser's), the visitor also sees the road distance and journey
time to each market and what the deal is worth **after transport**. The markets are then ordered **most profitable
first**: the best price per kg is not always the best deal once the trip is paid for.

| Slice | What | Status |
| --- | --- | --- |
| 1 | One product's latest price per market, ranked; sell or buy; wholesale or retail; older prices listed apart | Built |
| 2 | Gap from the best price, Highest/Lowest badges, links from the prices board; location, distance, journey time and the after-transport ranking | Built |
| 3 | Documentation, request limit | Built |

Route: `GET /market-prices/compare` (`market-prices.compare`), public. No route added or removed.

Not F13: price trends over time (F14, `market-prices.trends`, built on 2026-12-18: see
[F14-market-price-trends.md](F14-market-price-trends.md)), the nearby-markets list and map (F12), recording prices
(F11).

## 2. Decisions (agreed with Jarif, 2026-12-07 to 2026-12-08; the transport scope agreed by the team)

| # | Decision | Why |
| --- | --- | --- |
| D1 | All **34 F11 products** can be compared, each in its own unit (kg, litre, dozen), not only crops per kg. | F11 tracks all farm produce (F11 scope change, 2026-11-14). |
| D2 | **Sell** ranks the highest price first, **buy** the cheapest first. The price type is chosen separately; by default selling compares **wholesale** and buying **retail**. Wholesale and retail are never mixed in one ranking. | A farmer sells a lot to traders; a household buys a little. Either may need the other type. |
| D3 | Only **actual** prices count (no estimates, no withdrawn entries). "Latest" is F11's rule: newest `price_date`, then the latest session (evening, afternoon, morning), then the highest id. | Same meaning of "latest" as the F11 board. |
| D4 | Prices from the **last 7 days** (today and the 6 days before, Dhaka) are ranked. Markets whose latest price is older are listed separately, unranked, with their age. If no market is that recent, every latest price is ranked with its age and a warning. | A price from last month should not beat today's. |
| D5 | Each ranked price shows its **gap from the best price** in Taka and as a percent of the best (1 decimal, half up), and **Highest/Lowest** badges, only when the prices differ. | Requested by Jarif. |
| D6 | The visitor's **location** is set as in F12: a typed place (Nominatim), a map pin (Leaflet) or the browser's location. When a product is chosen and there is no location, the browser is **asked once per tab**; a refusal is remembered for the tab. | Requested by Jarif: if no location is typed or pinned, use the current one. |
| D7 | **Wholesale transport** = the goods one way (tonnes × km × **৳500 per tonne per km**) + the person's own trip one way (km × **৳40 per km**). Litres and dozens count as kg. | Requested by Jarif: selling, the goods go and the person comes back alone; buying, the person goes alone and the goods come back. |
| D8 | **Retail transport** = only the person's own trip, there and back (2 × km × ৳40). | Retail is carried by hand. |
| D9 | Both rates are **editable** on the page; the defaults are estimates. | Freight and fares differ by area and vehicle. |
| D10 | **Selling:** you get price × quantity − transport (negative = a loss). **Buying:** you pay price × quantity + transport. | Requested by Jarif. |
| D11 | **Retail is for up to 20 units** (kg, litre or dozen). More than that shows the prices but no transport figures, with a warning and a "Compare wholesale prices instead" button. | Requested by Jarif: retail transport counts no goods freight, so it is wrong for large amounts. |
| D12 | Default quantity **100** (wholesale) or **10** (retail). The field is left empty with the default as its placeholder. | So changing the type changes the default too. |
| D13 | With a location, markets are ordered **most profitable first** (selling: highest total; buying: lowest). Ties go to the shorter journey, then the market name; markets without a location come last. The first gets a "Most profitable" badge when at least two can be compared. The price badges stay on each market. Without a location, the price order of D2. | Requested by Jarif: the most profitable market must be rank 1; the best price can be anywhere. |
| D14 | **Journey time** is shown but never turned into money. | Jarif's decision: time has no agreed price. |
| D15 | After Compare, Enter, a place choice or the wholesale/retail buttons, the page **lands on the results** (`#results`), not the top. | Requested by Jarif. |
| D16 | The page is public, **30 pages a minute per visitor**, counted apart from F12's pages. | It may call the free OSRM and Nominatim services, like F12. |

## 3. Rules

### 3.1 Filters (`ComparePricesRequest`)

All GET query parameters, so a comparison can be refreshed or shared. Bangla digits are accepted.

| Parameter | Rule |
| --- | --- |
| `item` | One of the F11 product codes. Optional: without it the page only shows the form. |
| `mode` | `sell` (default) or `buy`. |
| `type` | `wholesale` or `retail`. Optional (D2). |
| `quantity` | Optional; more than 0, at most 1,000,000, 2 decimals. |
| `rate`, `travel` | Optional; 0 to 10,000, 2 decimals. |
| `lat` + `lng`, `q`, `place` | The location, as in F12 (`ChoosesLocation`): only places in Bangladesh. |

A wrong value sends the visitor back to the empty comparison page with the error shown.

### 3.2 The comparison (`PriceComparisonService::comparison()`)

- Two queries (the latest prices and their markets), however many markets there are.
- Ties in price are ordered by market name, then id, so the order never changes between visits.
- The gaps and badges are worked out in the service with brick/math, never with floats in the view.
- Contributor names and notes are never shown.

### 3.3 After transport (`PriceComparisonService::afterTransport()`)

- The km used is the distance shown (rounded to 0.1 km), so the visitor can check the sum.
- Each part (goods, trip, goods value) is rounded half up to paisa, so the parts shown add up to the total.
- Every ranked market is routed by road (F12's `MarketDistanceService::nearby()` with their ids and `routeAll`),
  25 markets per OSRM request, leaving now, so the ranking never mixes road and straight-line distances. Older,
  unranked markets are not routed.
- When OSRM is unavailable, the straight-line distance is used and the page says so (F12 D7).

Example (defaults, 100 kg wholesale potatoes, selling): Kawran Bazar pays ৳30/kg and is 10 km away:
3,000 − (0.1 × 10 × 500 = 500 + 10 × 40 = 400) = **৳2,100**.

### 3.4 Location and privacy

As F12 §3.1: rounded to 3 decimals (about 100 m) before use, never stored, sent only in the page address.

## 4. Database

No change. F13 reads `market_prices` and `markets`.

## 5. Code map

| Part | File |
| --- | --- |
| Route | `routes/modules/market-prices.php` (`market-prices.compare`, `throttle:30,1,market-price-compare`) |
| Controller | `app/Http/Controllers/PriceComparisonController.php` |
| Request | `app/Http/Requests/MarketPrices/ComparePricesRequest.php`; the location rules shared with F12 in `app/Http/Requests/Markets/ChoosesLocation.php` |
| Rules | `PriceComparisonService` (`comparison()`, `comparisonGaps()`, `exceedsRetailLimit()`, `afterTransport()` and its constants); the latest prices come from F11's `MarketPriceService::latestPrices()` |
| Location, distances | F12's `PlaceSearchService::locate()` and `MarketDistanceService::nearby()` |
| Model | `MarketPrice::daysOld()`, `ageLabel()` |
| View | `resources/views/market-prices/compare.blade.php`; "Compare markets" links in `market-prices/index.blade.php` |
| Browser | `public/js/price-compare.js` (current location, map pin), `public/css/markets.css`, `public/vendor/leaflet/` |
| Tests | `tests/Feature/MarketPrices/PriceComparisonTest.php` (23) and `PriceComparisonTransportTest.php` (19); OSRM and Nominatim are always faked |

## 6. Limits

- The transport rates are estimates; real freight depends on the vehicle, the load and the road. The visitor can
  change them.
- Freight is counted per tonne, not per truck: a small load is not charged for a whole vehicle.
- Journey times are F12's estimates (clear-road time × a traffic multiplier, F12 D2).
- The price compared is the market's latest recorded price, which may have changed since; each row shows its date.
- Browsers share the location only on `https://` pages or on `localhost`.

## 7. Implementation record

- **Slice 1** (2026-12-07, commit `bce2d6c`, branch `jarif/f13-market-price-comparison`): built with Claude Code at
  Jarif's request (see [ai-usage.md](../ai-usage.md)). Jarif tested it locally with test accounts and prices that
  Claude added at his request (local database, and the live site through its normal forms).
- **Slice 2** (2026-12-08, commit `0b6a700`): the gaps and badges, then the location and transport, folded into one
  commit at Jarif's request. Jarif changed the rules while testing: freight per tonne per km instead of per kg,
  your own trip added, the retail limit, most profitable first, landing on the results, then the ৳500 default.
- **Slice 3** (2026-12-08): the request limit (D16), this spec, [srs.md](../srs.md), [IA.md](../IA.md),
  [third-party.md](../third-party.md) and [ai-usage.md](../ai-usage.md).
- **Issue #78** (2026-12-08): with 49 markets, every ranked market is routed by road, 25 per OSRM request (one more
  test).
