# F12 — Market Location and Distance

Owner: Md. Abdullah Al Jarif (`jarifff`) · Issue: [#64](https://github.com/imoooooooon/KrishiBondhu/issues/64) ·
Sprint 2 · SRS row: R12 / F12 in [srs.md](../srs.md).

> **Living document.** Records the decisions for F12 and what F13 can rely on.
> Update it in the same PR as any change to F12 behaviour.

## 1. What F12 does

Anyone (signed in or not: farmers, buyers, farm-supply sellers) can find the local markets near a place. They set
where they are by **typing a place**, with **"Use my location"**, or by **clicking the map**, and say when they will
leave. Markets are listed nearest first with the **road distance** and an **estimated journey time in typical
traffic**. Under each market they see what it trades: the product groups with F11 prices recorded there in the last
30 days, and they can keep only the markets that trade one group (e.g. fish). Each market has a page with where it is,
the distance and time from the visitor, and links to its F11 prices and to OpenStreetMap.

| Slice | What | Routes | Status |
| --- | --- | --- | --- |
| 1 | Market coordinates; nearby list with road distance and journey time with traffic; typed place or "Use my location"; market page | `markets.index`, `markets.show` | Built |
| 2 | Map with a pin per market, click to choose a location; what each market trades and the "Markets that trade" filter | `markets.map` (and the filter on the other two) | Built |
| 3 | Documentation | — | Built |

Not F12: comparing prices across markets and the "which market pays most after transport" calculation (F13,
`market-prices.compare`), price trends (F14, `market-prices.trends`), and adding or editing markets and their coordinates
(`admin.markets.*`, still planned).

## 2. Decisions (agreed with Jarif, 2026-12-05)

| # | Decision | Why |
| --- | --- | --- |
| D1 | **Road distance**, not straight-line, from **OSRM** (OpenStreetMap routing, its free public server), called from the server with Laravel's HTTP client. No new Composer package. | Requested by Jarif: a farmer travels by road. Free, no key. |
| D2 | **Journey time = clear-road driving time × a traffic multiplier** for the departure time (Asia/Dhaka): rush hour (Sat–Thu 07:30–10:30 and 16:30–20:30) **× 2**, other daytime (06:00–22:00) **× 1.5**, Friday daytime **× 1.2**, night (22:00–06:00) **× 1.1**. Start times count, end times do not. The multipliers are **team assumptions, not measured data**, and the pages say "estimate". Jarif confirmed × 2 for rush hour. | Requested by Jarif: travel time must allow for traffic. Live traffic for Bangladesh needs a paid service (Google Routes API with a billing account); TomTom's traffic coverage for Bangladesh is unclear. OSRM has no traffic data. |
| D3 | The visitor chooses **today or tomorrow** and a **departure time** (default: now). | Farmers often leave before dawn, when roads are clear; tomorrow covers planning the night before. |
| D4 | **Typed place search** with **Nominatim** (OpenStreetMap's free place search), limited to Bangladesh. One result is used straight away; several are offered as choices. | Requested by Jarif, alongside "Use my location" and the map pin. Free, no key. |
| D5 | **"Use my location"** uses the browser's location (it asks permission). The server then names the area with Nominatim's reverse lookup, so the place box shows e.g. "Gulshan 2, Gulshan, Dhaka". | Requested by Jarif: the place box must never be blank once a location is set. |
| D6 | The **place box shows the place in use**. Left unchanged, the same location is used again (no new search); changed, the new text is searched. | So changing only the time or order does not search again. |
| D7 | If OSRM is unavailable or finds no road, the **straight-line distance** is shown, labelled "straight line", with no journey time. The pages never fail because of an outside service. | The free services give no guarantee. |
| D8 | **Map**: Leaflet 1.9.4 stored in `public/vendor/leaflet` (no npm, no CDN), OpenStreetMap tiles with their credit. | Named in the SRS (§2.5). Jarif decided no faculty approval is requested (see [third-party.md](../third-party.md)). |
| D9 | **What a market trades** = the product groups with **actual** F11 prices recorded there in the **last 30 days** (today and the 29 days before). Estimates and withdrawn entries do not count. Shown on the list, the map pins and the market page; the "Markets that trade" filter keeps only those markets. An empty result says a market may still trade it but nobody has recorded a price. | Requested by Jarif: a fish farmer should not see markets that do not trade fish. No new data is needed. |
| D10 | Market coordinates are `markets.latitude`/`longitude` (DECIMAL), **both or neither** (CHECK). A market without them is still used by F11 and listed as "Location not added yet". | Admins may add a market before its location is known. |
| D11 | The pages are **public** with no role check, limited to 30 pages a minute per visitor. No home page or header link (Jarif's decision); they are reached from Market prices and from each other. | Every role needs them; the limit protects the free services. |

## 3. Rules

### 3.1 Location

- Accepted as `lat` + `lng` (from "Use my location", a chosen search result, or the map), or `q` (a typed place).
- Only places inside a box around Bangladesh (latitude 20.5–26.7, longitude 87.9–92.8). Outside: "This location is
  outside Bangladesh", and nothing is sent anywhere.
- Bangla digits are accepted in the coordinates and the time.
- Before anything uses it, the location is **rounded to 3 decimal places (about 100 m)**.
- F12 stores nothing about the visitor: no table, no session value. The location travels in the page address. As on
  every page, Laravel itself remembers the address of the last page in the visitor's session (for "back" links) until
  the next page replaces it.

### 3.2 Distances and times (`MarketDistanceService`)

- Markets with a location are ordered by straight-line distance (haversine); the nearest **25** are sent to OSRM in
  **one** request (`/table/v1/driving`, the visitor as the only source). Results are cached for a day per rounded
  location and market list.
- With 49 markets, the list's markets beyond the nearest 25 show a labelled straight-line distance and no time.
- `nearby(..., routeAll: true)` routes every listed market instead, 25 per OSRM request (F13 uses this so its ranking
  never mixes road and straight-line distances). If any of those requests fails, every row is straight-line.
- Order: "Nearest by road" (default) by road km; "Shortest journey" by journey time.
- Minutes are rounded up, after removing floating-point noise (30 min × 1.1 is 33 min, not 34).
- `toMarket()` routes only one market for its page.

### 3.3 Place search (`PlaceSearchService`)

Nominatim's usage policy: at most **1 request per second for the whole website** (shared rate limiter; one wait,
then "not available right now"), an identifying User-Agent (`config/services.php`), results **cached for a week**,
one request per button press (no search-as-you-type). Labels are the first three parts of Nominatim's address,
at most 110 characters. Results in the page language first.

### 3.4 Map (`markets.map`)

- Pins come from the server as escaped JSON in `data-markets`; popups are built from text nodes, so a market name
  cannot inject markup. The server calls no outside service for this page.
- Clicking the map or "Use my location" sets the visitor's pin; "Find markets near here" opens `markets.index` with
  that point (and the product filter).
- Scroll-wheel zoom is off so the page scrolls past the map. Without JavaScript the markets are listed with a link to
  the place search.

## 4. Database

| Change | Detail |
| --- | --- |
| `markets.latitude` DECIMAL(8,6), `markets.longitude` DECIMAL(9,6), nullable | Migration `2026_12_05_400000_add_coordinates_to_markets_table` (forward-only add; `down()` drops them). |
| CHECK `markets_coordinates_check` | Both null, or both set within ±90 / ±180. |
| Coordinates of the 8 initial markets | Checked on OpenStreetMap (Nominatim) on 2026-12-05. Baneshwar Hat is the OSM marketplace; the others are the bazar or area point. |
| Mawa Ghat, the 9th market (issue #71) | Added with its coordinates by `2026_12_06_400000_add_mawa_ghat_to_markets` (checked on OpenStreetMap on 2026-12-06). |
| 40 markets across the country, 5 per division (issue #78) | Added by `2026_12_08_400000_add_markets_across_bangladesh` with coordinates checked on OpenStreetMap on 2026-12-08: the marketplace where OSM has it, otherwise the town or area point. Barinagar Bazar is recorded as Jashore Sadar, Jashore (OSM's upazila and district disagree there); Kuakata Fish Market stands for the Alipur and Mohipur landings. 49 markets in total. Running the migration again adds nothing; `down()` keeps any market with prices or special products. |

No new table. What a market trades is read from `market_prices` (one query).

## 5. Code map

| Part | File |
| --- | --- |
| Routes | `routes/modules/market-prices.php` (`markets.index`, `markets.map`, `markets.show`) |
| Controller | `app/Http/Controllers/MarketLocationController.php` |
| Request | `app/Http/Requests/Markets/NearbyMarketsRequest.php`; the location rules in `ChoosesLocation.php` (shared with F13) |
| Distances, traffic | `app/Services/MarketDistanceService.php` |
| Place search, area names | `app/Services/PlaceSearchService.php` |
| What markets trade | `MarketPriceService::groupsByMarket()` (F11's service) |
| Model | `Market::hasLocation()`, `openStreetMapUrl()` |
| Views | `resources/views/markets/` (`index`, `map`, `show`, `_distance`, `_attribution`, `_no-trading-markets`) |
| Browser | `public/js/markets.js` ("Use my location"), `public/js/markets-map.js`, `public/css/markets.css`, `public/vendor/leaflet/` |
| Settings | `config/services.php` (`osrm`, `nominatim`; `OSRM_BASE_URL`, `NOMINATIM_BASE_URL`, `NOMINATIM_USER_AGENT`, timeouts) |
| Tests | `tests/Feature/Markets/` (OSRM and Nominatim are always faked) |

## 6. For F13

- Use `MarketDistanceService::nearby()` / `toMarket()` for distance and time; do not call OSRM directly. Each row has
  `by_road`, `km`, `clear_minutes`, `traffic_minutes` (null when `by_road` is false) and `period`.
- A straight-line distance (`by_road` false) is not a road distance: say so if it is used for a transport cost.
- Use `MarketPriceService::groupsByMarket()` for what a market trades; F11 §6 still applies to prices.
- F13 (built 2026-12-08) shares the location fields (`ChoosesLocation`) and the place lookup
  (`PlaceSearchService::locate()`) with F12: a change to either changes both features. See
  [F13-market-price-comparison.md](F13-market-price-comparison.md).

## 7. Limits

- OSRM's public server and Nominatim are free and best-effort; heavy use would need our own servers.
- Clear-road times for Dhaka are optimistic, so even × 2 can be short of a real rush hour.
- Road distance is for a car. Boats, CNG and walking are not modelled.
- Browsers allow "Use my location" only on `https://` pages or `localhost`/`127.0.0.1`. On a Mac, Location Services
  must be on for the browser; the VS Code browser cannot share a location.

## 8. Implementation record

- **Slice 1** (2026-12-05, commit `4bec31a`, branch `jarif/f12-market-location-distance`): built with Claude Code at
  Jarif's request (see [ai-usage.md](../ai-usage.md)). Jarif tested it in Chrome and asked for the place box to show
  the place in use and for no spell-check underline on place names; both were added before the commit. 57 tests.
- **Slice 2** (2026-12-05, commit `ca3bca3`): map, what markets trade and the filter. 14 more tests. Jarif tested it
  locally with 38 test prices that Claude recorded at his request through `MarketPriceService::record()`, in his local
  database only (not committed, not on the server).
- **Issue #71** (2026-12-06): each market's page also lists the special products seen there in the last 30 days
  (F11 spec §8), and Mawa Ghat is a 9th market. The F12 tests that counted 8 markets now count 9.
- **Slice 3** (2026-12-05): this spec, [third-party.md](../third-party.md), [IA.md](../IA.md),
  [srs.md](../srs.md) and [ai-usage.md](../ai-usage.md).
- **Issue #78** (2026-12-08): 40 markets across all 8 divisions, and `routeAll` for F13. The tests that counted 9
  markets now count 49; the list's single OSRM request is checked to hold only the nearest 25.
