# Information architecture (IA) and route map

> **Living document.** This is the agreed structure of Krishi Bondhu: who uses it, how it is organised, and every
> URL. Teammates can add or change routes. Do it in the same PR as the code, following §6. Feature IDs refer to
> [docs/srs.md](srs.md). Visual rules are in [docs/design-system.md](design-system.md).

## 1. Principles

1. **One account, many roles.** A person can be a farmer, buyer, worker and more at once (SRS §2.3). URLs are organised by
   *task*, and role-only workspaces use a role prefix (`/farmer`, `/seller`, `/vet`, `/agent`, `/contributor`, `/worker`, `/admin`).
2. **Browse first, sign in to act.** Marketplace, prices, supplies, vets and jobs are public to read. Buying, posting,
   recording and requesting need an account.
3. **Every page has a route name, and code uses names, not paths.** Always write `route('marketplace.index')`, never `'/marketplace'`.
4. **RESTful and predictable.** Standard Laravel resource actions (`index, create, store, show, edit, update, destroy`),
   plural nouns, kebab-case URIs, no verbs in URIs except clear state changes (`/orders/{order}/cancel`).
5. **Bangla and English share one URL.** Language is a user preference (F24), not a URL prefix.
6. **One web app.** JSON endpoints (e.g. voice) are ordinary web routes for our own pages. There is no separate API backend.

## 2. Users and roles

| Role | Main areas | Workspace prefix |
| --- | --- | --- |
| Visitor (not signed in) | Browse marketplace, prices, supplies, vets, jobs; register | none |
| Buyer | Search, bulk requests, negotiate, cart, checkout, orders, payments | none (any signed-in user can buy) |
| Farmer | Crop listings and orders, cattle, guidance, treatments, jobs | `/farmer`, `/cattle`, `/guidance` |
| Agricultural worker | Find jobs, apply, bookings, groups | `/worker` |
| Insemination agent | Records for cattle shared with them | `/agent` |
| Market price contributor | Enter and update prices | `/contributor` |
| Veterinarian | Profile, visit requests | `/vet` |
| Agricultural product seller | Products and orders | `/seller` |
| Administrator | Users, listings, markets, complaints, activity | `/admin` |

## 3. Navigation

**Visitors (public header):** Marketplace · Market prices · Farm supplies · Cattle · Health · Farm jobs.
**Header actions:** language (EN / বাং), theme, cart, notifications (signed in), Log in / Join or Dashboard.
**Footer:** Buy and sell · Farm care · Project links.
**Signed in (app shell sidebar, every page except the landing page):** Dashboard · one group per role held (My farm ·
Sell farm supplies · Price recording · Veterinary practice · My work · Administration) · Buy and sell · Markets ·
Farm care · Farm jobs. **Top bar:** marketplace search, language, theme, cart, notifications. Details and the item list:
[design-system.md §5.1](design-system.md) and `resources/views/partials/app-sidebar.blade.php`.
**Dashboard (`/dashboard`):** role-aware home after sign-in: what needs attention (negotiations, new orders, complaints),
then a workspace module per area the user can use, with quick actions.
**Forms:** create and edit pages open as popups over the current page on wide screens (design-system.md §5.2). Their
URLs and route names are unchanged and still open as full pages.

```mermaid
flowchart LR
    Home["/ Home"] --> MP["/marketplace<br>Crops F1–F5"]
    Home --> MPR["/market-prices<br>F11–F14"]
    Home --> SHOP["/shop<br>Farm supplies F25"]
    Home --> CAT["/cattle<br>F6–F10"]
    Home --> HEALTH["/health<br>F15–F19"]
    Home --> JOBS["/jobs<br>F20–F22"]
    Home --> ACC["/login · /register"]
    ACC --> DASH["/dashboard"]
    DASH --> FARMER["/farmer/*"]
    DASH --> WORKER["/worker/*"]
    DASH --> AGENT["/agent/*"]
    DASH --> CONTRIB["/contributor/*"]
    DASH --> VET["/vet/*"]
    DASH --> SELLER["/seller/*"]
    DASH --> ADMIN["/admin/*"]
    MP --> CART["/cart → /checkout → /orders → payments F26"]
    SHOP --> CART
```

### Key journeys

| Journey | Path |
| --- | --- |
| Farmer sells a crop | `farmer.listings.create` → `farmer.listings.store` → `marketplace.show` → `farmer.orders.index` |
| Buyer buys a small amount | `marketplace.index` → `marketplace.show` → `cart.items.store` → `cart.show` → `checkout.show` → `checkout.store` → `payments.store` → `orders.show` |
| Buyer buys in bulk | `bulk-requests.create` → farmers `bulk-requests.bids.store` → `bulk-requests.bids.accept`, or `marketplace.offers.store` → `negotiations.show` (counter/accept) → order |
| Farmer records breeding | `cattle.show` → `breeding-check.create` → `cattle.inseminations.create` → `cattle.pregnancies.create` → `pregnancies.calving` |
| Farmer gets soil guidance | `guidance.soil.create` → `guidance.soil.store` (asks the AI service) → `guidance.soil.show` (result, or failure with `guidance.soil.retry`) → `guidance.soil.index` (history) |
| Farmer gets help for a sick cow | `guidance.animal-health.create` → `guidance.animal-health.store` → `guidance.animal-health.show` (urgency first, then AI guidance or `guidance.animal-health.retry`) → `vets.index` (filtered by species) → `visit-requests.show`; optionally `guidance.animal-health.treatment` → `treatments.create` |
| `PATCH /visit-requests/{visitRequest}/cancel` | `visit-requests.cancel` | Farmer (request owner, pending only) | Cancel a pending farm-visit request (F18) |
| Farmer hires workers | `farmer.jobs.create` → workers `jobs.applications.store` → `farmer.jobs.applications.update` → `farmer.jobs.bookings.store` → `bookings.show` |

## 4. Conventions

| Topic | Rule |
| --- | --- |
| Route files | `routes/web.php` includes one file per area from `routes/modules/`. Add routes to your area's file. |
| Names | `area.resource.action`, e.g. `farmer.listings.create`. Resource routes get names automatically. |
| URIs | kebab-case plurals: `/bulk-requests`, `/market-prices/compare`. Nested only one level (`/cattle/{cattle}/inseminations`, shallow for record pages). |
| Parameters | Named after the model in camelCase: `{listing}`, `{bulkRequest}`, `{visitRequest}`. Use route-model binding. |
| Static before dynamic | Put fixed segments above parameters (`/markets/map` before `/markets/{market}`). |
| Controllers | One resource controller per model/workflow in `app/Http/Controllers` (sub-folders allowed, e.g. `Farmer/`). Keep business rules in models or `app/Services` (SRS §2.5), not in controllers or views. |
| Forms | Validate with Form Requests (`php artisan make:request`). Use the shared Blade components. |
| Access | Add `auth` / role middleware or policies when authentication exists. The intended rule for each route is in §5. |
| Status codes | Planned routes: GET shows a "planned page" (200); other methods return 501 until built. |

## 5. Route map

All routes below are **registered now**. Until built, they point at `App\Http\Controllers\PlannedController`.
The tables are generated from `php artisan route:list`. If you change routes, update the matching table in the same PR.

### 5.1 Platform

File: `routes/web.php` · 2 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/` | `home` | — | Public (`HomeController`: the "আজ বাজারে" news slider at the top, issue #71) |
| `GET` | `/design-system` | `design-system` | — | Public |

### 5.2 Accounts

File: `routes/modules/account.php` · 25 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/account/preferences` | `preferences.edit` | F24 | Auth |
| `PATCH` | `/account/preferences` | `preferences.update` | F24 | Auth |
| `GET` | `/account/profile` | `profile.edit` | Supporting | Auth |
| `PATCH` | `/account/profile` | `profile.update` | Supporting | Auth |
| `GET` | `/account/roles` | `roles.index` | Supporting | Auth |
| `POST` | `/account/roles` | `roles.store` | Supporting | Auth |
| `DELETE` | `/account/roles/{role}` | `roles.destroy` | Supporting | Auth |
| `GET` | `/dashboard` | `dashboard` | Supporting | Auth |
| `GET` | `/forgot-password` | `password.request` | Supporting (not a feature) | Guest |
| `POST` | `/forgot-password` | `password.email` | Supporting (not a feature) | Guest |
| `GET` | `/login` | `login` | Supporting (not a feature) | Guest |
| `POST` | `/login` | `login.store` | Supporting (not a feature) | Guest |
| `POST` | `/logout` | `logout` | Supporting | Auth |
| `GET` | `/notifications` | `notifications.index` | Supporting (F5, F10, F19 status updates) | Auth |
| `POST` | `/notifications/read-all` | `notifications.read-all` | Supporting (F5, F10, F19 status updates) | Auth |
| `PATCH` | `/notifications/{notification}/read` | `notifications.read` | Supporting (F5, F10, F19 status updates) | Auth |
| `POST` | `/preferences/locale` | `preferences.locale` | F24 | Public |
| `GET` | `/register` | `register` | Supporting (not a feature) | Guest |
| `POST` | `/register` | `register.store` | Supporting (not a feature) | Guest |
| `GET` | `/reminders` | `reminders.index` | F10, F19 | Auth |
| `PATCH` | `/reminders/{reminder}/done` | `reminders.complete` | F10, F19 | Auth |
| `POST` | `/reset-password` | `password.update` | Supporting (not a feature) | Guest |
| `GET` | `/reset-password/{token}` | `password.reset` | Supporting (not a feature) | Guest |
| `POST` | `/voice/speak` | `voice.speak` | F23 | Auth |
| `POST` | `/voice/transcribe` | `voice.transcribe` | F23 | Auth |

### 5.3 Marketplace

File: `routes/modules/marketplace.php` · 43 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/bulk-requests` | `bulk-requests.index` | F2 | Auth (`?view=mine` for everyone; `open` and `my-bids` need the Farmer role) |
| `POST` | `/bulk-requests` | `bulk-requests.store` | F2 | Auth (any account can buy; the poster is the request's buyer) |
| `GET` | `/bulk-requests/create` | `bulk-requests.create` | F2 | Auth (any account can buy) |
| `GET` | `/bulk-requests/{bulkRequest}` | `bulk-requests.show` | F2 | The request's buyer; a farmer while it takes offers or after offering; others 404 |
| `POST` | `/bulk-requests/{bulkRequest}/bids` | `bulk-requests.bids.store` | F2 | Farmer (403 without the role or on your own request) |
| `POST` | `/bulk-requests/{bulkRequest}/bids/{bid}/accept` | `bulk-requests.bids.accept` | F2 | The request's buyer (others 404; `{bid}` scoped to the request) |
| `PATCH` | `/bulk-requests/{bulkRequest}/close` | `bulk-requests.close` | F2 | The request's buyer (others 404) |
| `GET` | `/cart` | `cart.show` | F5, F25 | Auth (own cart; lines grouped under the seller's name, with tick boxes; holds no stock) |
| `POST` | `/cart/items` | `cart.items.store` | F5, F25 | Auth, any account except the item's owner (403); published items only (404); 30 cart changes per minute |
| `PATCH` | `/cart/items/{item}` | `cart.items.update` | F5, F25 | Auth (own cart line, others 404; sends the cart version); 30 cart changes per minute |
| `DELETE` | `/cart/items/{item}` | `cart.items.destroy` | F5, F25 | Auth (own cart line, others 404; sends the cart version); 30 cart changes per minute |
| `GET` | `/checkout` | `checkout.show` | F5, F4 | Auth: review one order (`seller` + `catalog` = a cart group, `items[]` = only its ticked lines; `award` = own F2 selected offer; `agreement` = own F3 agreed price; others 404). F4: `delivery` and `district` hold the buyer's choice; confirming needs a known cost |
| `GET` | `/crop-listing-photos/{photo}/{variant}` | `crop-listing-photos.show` | F1 | Public while the listing is published; its owner while hidden; nobody once removed (`variant`: `thumb` or `display`) |
| `POST` | `/checkout` | `checkout.store` | F5, F4 | Auth: confirm the reviewed order (`review_token` only); 10 per minute |
| `GET` | `/farmer/listings` | `farmer.listings.index` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `POST` | `/farmer/listings` | `farmer.listings.store` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `GET` | `/farmer/listings/create` | `farmer.listings.create` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `GET` | `/farmer/listings/{listing}` | `farmer.listings.show` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `PUT|PATCH` | `/farmer/listings/{listing}` | `farmer.listings.update` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `DELETE` | `/farmer/listings/{listing}` | `farmer.listings.destroy` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `GET` | `/farmer/listings/{listing}/edit` | `farmer.listings.edit` | F1 | Farmer (one listing: its owner; other farmers get 404) |
| `GET` | `/farmer/orders` | `farmer.orders.index` | F5 | Farmer: crop orders received (`filter`: `all`, `placed`, `processing`, `completed`, `cancelled`) |
| `GET` | `/farmer/orders/{order}` | `farmer.orders.show` | F5 | Farmer: the order's seller, crop orders only (others 404) |
| `PATCH` | `/farmer/orders/{order}/status` | `farmer.orders.status` | F5 | Farmer: the order's seller (`status`: `processing`, then `completed`); 30 per minute |
| `GET` | `/marketplace` | `marketplace.index` | F2, F1 | Public (published listings only; F2 search: `q`, `area`, `quality`, `unit`, `min_price`, `max_price`) |
| `GET` | `/marketplace/crops/{listing}` | `marketplace.show` | F2, F1 | Public (published listings only, otherwise 404) |
| `POST` | `/marketplace/crops/{listing}/offers` | `marketplace.offers.store` | F3 | Auth, any account except the listing's farmer (403); published lots with bulk offers only (hidden: 404); 10 new offers per minute |
| `GET` | `/negotiations` | `negotiations.index` | F3 | Auth (own negotiations as buyer or seller; `filter`: `all`, `your-turn`, `completed`) |
| `GET` | `/negotiations/{negotiation}` | `negotiations.show` | F3 | Auth (the negotiation's buyer or seller; others 404; `confirm`: `decline`, `withdraw`) |
| `POST` | `/negotiations/{negotiation}/accept` | `negotiations.accept` | F3 | Auth (the negotiation's buyer or seller, others 404; only the latest proposal's recipient, 403); 30 replies per minute |
| `POST` | `/negotiations/{negotiation}/counter` | `negotiations.counter` | F3 | Auth (the negotiation's buyer or seller, others 404; only the latest proposal's recipient, 403); 30 replies per minute |
| `POST` | `/negotiations/{negotiation}/reject` | `negotiations.reject` | F3 | Auth (the negotiation's buyer or seller, others 404; only the latest proposal's recipient, 403); declines; 30 replies per minute |
| `POST` | `/negotiations/{negotiation}/withdraw` | `negotiations.withdraw` | F3 | Auth (the negotiation's buyer or seller, others 404; only the latest proposal's author, 403); 30 replies per minute |
| `GET` | `/orders` | `orders.index` | F5 | Auth: own purchases (`filter` as above) |
| `GET` | `/orders/{order}` | `orders.show` | F5 | Auth: the order's buyer (others 404; `confirm=cancel` shows the cancellation box) |
| `POST` | `/orders/{order}/cancel` | `orders.cancel` | F5 | Auth: the order's buyer, only while placed (409 after processing started); 30 per minute |
| `POST` | `/orders/{order}/payments` | `payments.store` | F26 | Auth: the order's buyer (others 404), after processing started; 10 per minute |
| `POST` | `/payments/callback/cancel` | `payments.callback.cancel` | F26 | Payment provider, through the buyer's browser (no session, no CSRF); 60 per minute |
| `POST` | `/payments/callback/fail` | `payments.callback.fail` | F26 | Payment provider, through the buyer's browser (no session, no CSRF); 60 per minute |
| `POST` | `/payments/callback/success` | `payments.callback.success` | F26 | Payment provider, through the buyer's browser (no session, no CSRF); 60 per minute |
| `POST` | `/payments/ipn` | `payments.ipn` | F26 | Payment provider's server (no session, no CSRF; a success is checked with the provider); 60 per minute |
| `GET` | `/payments/{payment}` | `payments.show` | F26 | Auth: the order's buyer (others 404) |
| `POST` | `/payments/{payment}/check` | `payments.check` | F26 | Auth: the order's buyer (others 404); asks the provider again; 10 per minute |

### 5.4 Cattle

File: `routes/modules/cattle.php` · 33 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/agent/cattle` | `agent.cattle.index` | F7 | Insemination agent |
| `GET` | `/agent/inseminations` | `agent.inseminations.index` | F7 | Insemination agent |
| `GET` | `/breeding-check` | `breeding-check.create` | F9 | Auth: a farmer checks their own active cow (`cattle` preselects it) with their own bull or an external reference; other accounts see an explanation (agents get the check inside F7's service form) |
| `POST` | `/breeding-check` | `breeding-check.store` | F9 | Auth, Farmer role (403 otherwise): runs the check, saves nothing; 30 per minute |
| `GET` | `/cattle` | `cattle.index` | F6 | Farmer (own cattle; another farmer gets 404) |
| `POST` | `/cattle` | `cattle.store` | F6 | Farmer (own cattle; another farmer gets 404) |
| `GET` | `/cattle/create` | `cattle.create` | F6 | Farmer (own cattle; another farmer gets 404) |
| `GET` | `/cattle/{cattle}` | `cattle.show` | F6 | Farmer (own cattle; another farmer gets 404) |
| `PUT|PATCH` | `/cattle/{cattle}` | `cattle.update` | F6 | Farmer (own cattle; another farmer gets 404) |
| `DELETE` | `/cattle/{cattle}` | `cattle.destroy` | F6 | Farmer (own cattle; another farmer gets 404) |
| `POST` | `/cattle/{cattle}/agents` | `cattle.agents.store` | F7 | Farmer (own cattle) |
| `DELETE` | `/cattle/{cattle}/agents/{agent}` | `cattle.agents.destroy` | F7 | Farmer (own cattle) |
| `GET` | `/cattle/{cattle}/edit` | `cattle.edit` | F6 | Farmer (own cattle; another farmer gets 404) |
| `GET` | `/cattle/{cattle}/health-history/create` | `cattle.health-history.create` | F6 | Farmer (own, active cattle) |
| `POST` | `/cattle/{cattle}/health-history` | `cattle.health-history.store` | F6 | Farmer (own, active cattle) |
| `GET` | `/cattle/{cattle}/health-history/{entry}/edit` | `cattle.health-history.edit` | F6 | Farmer (own, active cattle; the entry must belong to this animal) |
| `PUT|PATCH` | `/cattle/{cattle}/health-history/{entry}` | `cattle.health-history.update` | F6 | Farmer (own, active cattle; the entry must belong to this animal) |
| `GET` | `/cattle/{cattle}/photo/{variant}` | `cattle.photo` | F6 | Farmer (own cattle only; `variant`: `thumb` or `display`) |
| `GET` | `/cattle/{cattle}/family-tree` | `cattle.family-tree` | F8 | Farmer (own cattle; another farmer gets 404). `?edit=parents` opens the parent editor (active animals), `?calves_page=N` pages the calves |
| `GET` | `/cattle/{cattle}/inseminations` | `cattle.inseminations.index` | F7 | Insemination agent (shared cattle); farmer can view |
| `POST` | `/cattle/{cattle}/inseminations` | `cattle.inseminations.store` | F7 | Insemination agent (shared cattle); farmer can view |
| `GET` | `/cattle/{cattle}/inseminations/create` | `cattle.inseminations.create` | F7 | Insemination agent (shared cattle); farmer can view |
| `PUT` | `/cattle/{cattle}/parents` | `cattle.parents.update` | F8 | Farmer (own, active cattle; another farmer gets 404). Rate limited with F6's 30 changes per minute |
| `GET` | `/cattle/{cattle}/pregnancies` | `cattle.pregnancies.index` | F10 | Farmer (own cattle) |
| `POST` | `/cattle/{cattle}/pregnancies` | `cattle.pregnancies.store` | F10 | Farmer (own cattle) |
| `GET` | `/cattle/{cattle}/pregnancies/create` | `cattle.pregnancies.create` | F10 | Farmer (own cattle) |
| `GET` | `/inseminations/{insemination}` | `inseminations.show` | F7 | Insemination agent (shared cattle); farmer can view |
| `PUT|PATCH` | `/inseminations/{insemination}` | `inseminations.update` | F7 | Insemination agent (shared cattle); farmer can view |
| `GET` | `/inseminations/{insemination}/edit` | `inseminations.edit` | F7 | Insemination agent (shared cattle); farmer can view |
| `GET` | `/pregnancies/{pregnancy}` | `pregnancies.show` | F10 | Farmer (own cattle) |
| `PUT|PATCH` | `/pregnancies/{pregnancy}` | `pregnancies.update` | F10 | Farmer (own cattle) |
| `POST` | `/pregnancies/{pregnancy}/calving` | `pregnancies.calving` | F10 | Farmer (own cattle) |
| `GET` | `/pregnancies/{pregnancy}/edit` | `pregnancies.edit` | F10 | Farmer (own cattle) |

### 5.5 Market prices

File: `routes/modules/market-prices.php` · 20 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/contributor/prices` | `contributor.prices.index` | F11 | Market price contributor (own entries only) |
| `POST` | `/contributor/prices` | `contributor.prices.store` | F11 | Market price contributor (own entries only) |
| `GET` | `/contributor/prices/create` | `contributor.prices.create` | F11 | Market price contributor (own entries only) |
| `PUT|PATCH` | `/contributor/prices/{price}` | `contributor.prices.update` | F11 | Market price contributor (own entry, within 7 days; other contributors get 404) |
| `DELETE` | `/contributor/prices/{price}` | `contributor.prices.destroy` | F11 | Market price contributor (own entry, within 7 days): **withdraws** (soft delete with a reason), never erases |
| `GET` | `/contributor/prices/{price}/edit` | `contributor.prices.edit` | F11 | Market price contributor (own entry, within 7 days; other contributors get 404) |
| `GET` | `/contributor/special-products` | `contributor.special-products.index` | F11 (special products) | Market price contributor (own entries only) |
| `POST` | `/contributor/special-products` | `contributor.special-products.store` | F11 (special products) | Market price contributor; 10 a minute and 10 a day per account |
| `GET` | `/contributor/special-products/create` | `contributor.special-products.create` | F11 (special products) | Market price contributor |
| `PUT|PATCH` | `/contributor/special-products/{special}` | `contributor.special-products.update` | F11 (special products) | Market price contributor (own entry, within 7 days; other contributors get 404) |
| `DELETE` | `/contributor/special-products/{special}` | `contributor.special-products.destroy` | F11 (special products) | Market price contributor (own entry, within 7 days): **withdraws** (soft delete with a reason), never erases |
| `GET` | `/contributor/special-products/{special}/edit` | `contributor.special-products.edit` | F11 (special products) | Market price contributor (own entry, within 7 days; other contributors get 404) |
| `GET` | `/market-prices` | `market-prices.index` | F11 | Public (filters `group`, `item`, `market`, `type`) |
| `GET` | `/market-prices/compare` | `market-prices.compare` | F13 | Public, 30 a minute per visitor (`item`, `mode`, `type`, `quantity`, `rate`, `travel`; location `lat`+`lng` or `q`, `place`) |
| `GET` | `/market-prices/trends` | `market-prices.trends` | F14 | Public |
| `GET` | `/markets` | `markets.index` | F12 | Public (location `lat`+`lng` or `q`; `place`, `day`, `time`, `sort`, `group`) |
| `GET` | `/markets/map` | `markets.map` | F12 | Public (`group`; optional `lat`+`lng` for the visitor's pin) |
| `GET` | `/markets/{market}` | `markets.show` | F12 | Public (numeric id; optional location and departure as on `markets.index`) |
| `GET` | `/special-products/{special}` | `special-products.show` | F11 (special products) | Public (numeric id; withdrawn ones are not found) |
| `GET` | `/special-products/{special}/photo/{variant}` | `special-products.photo` | F11 (special products) | Public while not withdrawn (`variant`: `thumb` or `display`; private disk, `no-store`) |

### 5.6 Health

File: `routes/modules/health.php` · 38 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/guidance/animal-health` | `guidance.animal-health.index` | F17 | Farmer |
| `POST` | `/guidance/animal-health` | `guidance.animal-health.store` | F17 | Farmer |
| `GET` | `/guidance/animal-health/create` | `guidance.animal-health.create` | F17 | Farmer |
| `GET` | `/guidance/animal-health/{record}` | `guidance.animal-health.show` | F17 | Farmer |
| `POST` | `/guidance/animal-health/{record}/retry` | `guidance.animal-health.retry` | F17 | Farmer (owner) |
| `POST` | `/guidance/animal-health/{record}/treatment` | `guidance.animal-health.treatment` | F17 | Farmer (owner) |
| `GET` | `/guidance/animal-health/{record}/photo` | `guidance.animal-health.photo` | F17 | Farmer (owner) |
| `GET` | `/guidance/crop-health` | `guidance.crop-health.index` | F16 | Farmer |
| `POST` | `/guidance/crop-health` | `guidance.crop-health.store` | F16 | Farmer |
| `GET` | `/guidance/crop-health/create` | `guidance.crop-health.create` | F16 | Farmer |
| `GET` | `/guidance/crop-health/{record}` | `guidance.crop-health.show` | F16 | Farmer (owner) |
| `GET` | `/guidance/crop-health/{record}/photo` | `guidance.crop-health.photo` | F16 | Farmer (owner) |
| `POST` | `/guidance/crop-health/{record}/retry` | `guidance.crop-health.retry` | F16 | Farmer (owner) |
| `POST` | `/guidance/crop-health/{record}/treatment` | `guidance.crop-health.treatment` | F16 → F19 | Farmer (owner) |
| `GET` | `/guidance/soil` | `guidance.soil.index` | F15 | Farmer |
| `POST` | `/guidance/soil` | `guidance.soil.store` | F15 | Farmer |
| `GET` | `/guidance/soil/create` | `guidance.soil.create` | F15 | Farmer |
| `GET` | `/guidance/soil/{record}` | `guidance.soil.show` | F15 | Farmer (owner) |
| `GET` | `/guidance/soil/{record}/photo` | `guidance.soil.photo` | F15 | Farmer (owner) |
| `POST` | `/guidance/soil/{record}/retry` | `guidance.soil.retry` | F15 | Farmer (owner) |
| `GET` | `/health` | `health.index` | F15–F19 hub | Public |
| `GET` | `/treatments` | `treatments.index` | F19 | Farmer |
| `POST` | `/treatments` | `treatments.store` | F19 | Farmer |
| `GET` | `/treatments/create` | `treatments.create` | F19 | Farmer |
| `GET` | `/treatments/{treatment}` | `treatments.show` | F19 | Farmer |
| `PUT|PATCH` | `/treatments/{treatment}` | `treatments.update` | F19 | Farmer |
| `DELETE` | `/treatments/{treatment}` | `treatments.destroy` | F19 | Farmer |
| `GET` | `/treatments/{treatment}/edit` | `treatments.edit` | F19 | Farmer |
| `GET` | `/vet/profile` | `vet.profile.edit` | F18 | Veterinarian |
| `PATCH` | `/vet/profile` | `vet.profile.update` | F18 | Veterinarian |
| `GET` | `/vet/visit-requests` | `vet.visit-requests.index` | F18 | Veterinarian |
| `PATCH` | `/vet/visit-requests/{visitRequest}` | `vet.visit-requests.update` | F18 | Veterinarian |
| `GET` | `/vets` | `vets.index` | F18 | Public |
| `GET` | `/vets/{vet}` | `vets.show` | F18 | Public |
| `POST` | `/vets/{vet}/visit-requests` | `vets.visit-requests.store` | F18 | Farmer |
| `GET` | `/visit-requests` | `visit-requests.index` | F18 | Farmer |
| `GET` | `/visit-requests/{visitRequest}` | `visit-requests.show` | F18 | Farmer |
| `PATCH /visit-requests/{visitRequest}/cancel` | `visit-requests.cancel` | Farmer (request owner, pending only) | Cancel a pending farm-visit request (F18) |

### 5.7 Jobs

File: `routes/modules/jobs.php` · 34 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/bookings` | `bookings.index` | F21 | Auth (farmer, applicant or booked worker) |
| `GET` | `/bookings/{booking}` | `bookings.show` | F21 | Auth (farmer, applicant or booked worker) |
| `POST` | `/bookings/{booking}/cancel` | `bookings.cancel` | F21 | Auth (farmer or applicant), until the day before the work |
| `POST` | `/bookings/{booking}/completion` | `bookings.completion.store` | F21 | Auth (farmer or applicant), from the work date on |
| `PATCH` | `/bookings/{booking}/completion` | `bookings.completion.update` | F21 | Auth (the side that did not send the report) |
| `GET` | `/complaints` | `complaints.index` | F22 | Auth (only one's own complaints) |
| `POST` | `/complaints` | `complaints.store` | F22 | Auth (the job's farmer, an applicant or roster worker of the job, or a party to the booking; 10 per minute) |
| `GET` | `/complaints/create` | `complaints.create` | F22 | Auth (same rule as `complaints.store`; `?job=` or `?booking=`) |
| `GET` | `/complaints/{complaint}` | `complaints.show` | F22 | Auth (the complainant only; others 404) |
| `GET` | `/farmer/jobs` | `farmer.jobs.index` | F20 | Farmer |
| `POST` | `/farmer/jobs` | `farmer.jobs.store` | F20 | Farmer |
| `GET` | `/farmer/jobs/create` | `farmer.jobs.create` | F20 | Farmer |
| `GET` | `/farmer/jobs/{job}` | `farmer.jobs.show` | F20 | Auth (open job, or job owner) |
| `PUT|PATCH` | `/farmer/jobs/{job}` | `farmer.jobs.update` | F20 | Farmer (job owner) |
| `GET` | `/farmer/jobs/{job}/applications` | `farmer.jobs.applications.index` | F21 | Farmer (job owner) |
| `GET` | `/farmer/jobs/{job}/applications/{application}` | `farmer.jobs.applications.show` | F21 | Farmer (job owner) |
| `PATCH` | `/farmer/jobs/{job}/applications/{application}` | `farmer.jobs.applications.update` | F21 | Farmer (job owner) |
| `POST` | `/farmer/jobs/{job}/bookings` | `farmer.jobs.bookings.store` | F21 | Farmer (job owner) |
| `PATCH` | `/farmer/jobs/{job}/close` | `farmer.jobs.close` | F20 | Farmer (job owner) |
| `GET` | `/farmer/jobs/{job}/edit` | `farmer.jobs.edit` | F20 | Farmer (job owner) |
| `GET` | `/jobs` | `jobs.index` | F20 | Public |
| `GET` | `/jobs/{job}` | `jobs.show` | F20 | Public (open job dated today or later); job owner for closed and past jobs |
| `POST` | `/jobs/{job}/applications` | `jobs.applications.store` | F21 | Agricultural worker |
| `GET` | `/worker/applications` | `worker.applications.index` | F21 | Agricultural worker |
| `GET` | `/worker/applications/{application}` | `worker.applications.show` | F21 | Applicant, group leader or worker on the roster |
| `PATCH` | `/worker/applications/{application}` | `worker.applications.update` | F21 | Applicant or group leader |
| `GET` | `/worker/groups` | `worker.groups.index` | F21 | Agricultural worker |
| `POST` | `/worker/groups` | `worker.groups.store` | F21 | Agricultural worker |
| `GET` | `/worker/groups/create` | `worker.groups.create` | F21 | Agricultural worker |
| `GET` | `/worker/groups/{group}` | `worker.groups.show` | F21 | Group leader, members and invited workers |
| `PUT|PATCH` | `/worker/groups/{group}` | `worker.groups.update` | F21 | Group leader |
| `DELETE` | `/worker/groups/{group}` | `worker.groups.destroy` | F21 | Group leader |
| `GET` | `/worker/groups/{group}/edit` | `worker.groups.edit` | F21 | Group leader |
| `POST` | `/worker/groups/{group}/members` | `worker.groups.members.store` | F21 | Group leader |
| `DELETE` | `/worker/groups/{group}/members/{membership}` | `worker.groups.members.destroy` | F21 | Group leader, or the member themself |
| `PATCH` | `/worker/groups/{group}/membership` | `worker.groups.membership.update` | F21 | The invited worker |

### 5.8 Farm supplies

File: `routes/modules/shop.php` · 14 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/seller/orders` | `seller.orders.index` | F25, F5 | Agricultural product seller: farm-supply orders received (`filter` as for orders) |
| `GET` | `/seller/orders/{order}` | `seller.orders.show` | F25, F5 | Agricultural product seller: the order's seller, supply orders only (others 404) |
| `PATCH` | `/seller/orders/{order}/status` | `seller.orders.status` | F25, F5 | Agricultural product seller: the order's seller (`status`: `processing`, then `completed`); 30 per minute |
| `GET` | `/seller/products` | `seller.products.index` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `POST` | `/seller/products` | `seller.products.store` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `GET` | `/seller/products/create` | `seller.products.create` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `GET` | `/seller/products/{product}` | `seller.products.show` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `PUT|PATCH` | `/seller/products/{product}` | `seller.products.update` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `DELETE` | `/seller/products/{product}` | `seller.products.destroy` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `GET` | `/seller/products/{product}/edit` | `seller.products.edit` | F25 | Agricultural product seller (one product: its owner; other sellers get 404) |
| `GET` | `/shop` | `shop.index` | F25 | Public (published products only; filters `q`, `category`, `min_price`, `max_price`, `in_stock`) |
| `GET` | `/shop/products/{product}` | `shop.show` | F25 | Public (published products only, otherwise 404) |
| `GET` | `/shop/products/{product}/photo/{variant}` | `shop.photo` | F25 | Public while the product is published; its seller while hidden; nobody once removed (`variant`: `thumb` or `display`) |
| `POST` | `/shop/products/{product}/offers` | `shop.offers.store` | F25, F3 | Auth, any account except the product's seller (403); published products with bulk offers only (hidden: 404); 10 new offers per minute |

### 5.9 Administration

File: `routes/modules/admin.php` · 16 routes

| Method | URI | Route name | Feature | Access (when auth is built) |
| --- | --- | --- | --- | --- |
| `GET` | `/admin` | `admin.dashboard` | Administration (SRS §2.2) | Administrator |
| `GET` | `/admin/activity` | `admin.activity` | Administration (SRS §2.2) | Administrator |
| `GET` | `/admin/complaints` | `admin.complaints.index` | F22 | Administrator (complaints they are involved in are left out) |
| `GET` | `/admin/complaints/{complaint}` | `admin.complaints.show` | F22 | Administrator not involved in the complaint or its job |
| `PATCH` | `/admin/complaints/{complaint}` | `admin.complaints.update` | F22 | Administrator not involved in the complaint or its job |
| `GET` | `/admin/listings` | `admin.listings.index` | Administration (SRS §2.2) | Administrator |
| `PATCH` | `/admin/listings/{listing}` | `admin.listings.update` | Administration (SRS §2.2) | Administrator |
| `GET` | `/admin/markets` | `admin.markets.index` | Supports F11, F12 | Administrator |
| `POST` | `/admin/markets` | `admin.markets.store` | Supports F11, F12 | Administrator |
| `GET` | `/admin/markets/create` | `admin.markets.create` | Supports F11, F12 | Administrator |
| `PUT|PATCH` | `/admin/markets/{market}` | `admin.markets.update` | Supports F11, F12 | Administrator |
| `DELETE` | `/admin/markets/{market}` | `admin.markets.destroy` | Supports F11, F12 | Administrator |
| `GET` | `/admin/markets/{market}/edit` | `admin.markets.edit` | Supports F11, F12 | Administrator |
| `GET` | `/admin/users` | `admin.users.index` | Administration (SRS §2.2) | Administrator |
| `GET` | `/admin/users/{user}` | `admin.users.show` | Administration (SRS §2.2) | Administrator |
| `PATCH` | `/admin/users/{user}` | `admin.users.update` | Administration (SRS §2.2) | Administrator |

## 6. Building a planned route (how to change this map)

1. Find your route in §5 and its file in `routes/modules/`.
2. Create your controller (`php artisan make:controller Farmer/CropListingController --resource`), model, migration and views.
3. Swap the controller and **keep the URI and the route name**:

   ```php
   // before
   Route::resource('farmer/listings', PlannedController::class)->names('farmer.listings')->parameters(['listings' => 'listing']);
   // after
   Route::resource('farmer/listings', CropListingController::class)->names('farmer.listings')->parameters(['listings' => 'listing']);
   ```

   If only some actions are ready, split them: keep `->only([...])` on your controller and leave the rest on `PlannedController` for now.
4. Add the access rule from §5. Authentication exists: wrap signed-in routes in `Route::middleware('auth')`, and check
   roles with `$request->user()->hasRole(Role::FARMER)` (constants in `App\Models\Role`) or a policy.
   `RouteMapTest` expects parameter-free `auth` pages to redirect guests to `login`.
5. Need a new route? Add it to the right module file, give it a name following §4, add a row to §5, and mention it in your PR.
   Renaming or removing a route others use needs a quick team agreement, because their links depend on it.
6. Payment provider callbacks (`payments.callback.*`, `payments.ipn`) run without the `web` middleware group (no CSRF, no session;
   see `routes/modules/marketplace.php`) and must ask the provider's validation API before marking anything paid.
7. Run `composer check`. The route tests fail if a route has no name or a parameter-free page does not render.

## 7. Open IA questions (decide as features are built)

- Home page content and dashboard cards per role (owners of the related features to propose).
- Whether saved form progress (F24) uses server drafts or browser storage. No route is reserved yet.
- Map provider integration details for `vets.index` (`markets.map` uses Leaflet 1.9.4 from `public/vendor/leaflet` and OpenStreetMap tiles: see [features/F12-market-location-distance.md](features/F12-market-location-distance.md)).
- Whether admins also need direct edit access to cattle or price records (not in the SRS today).

## Change log

| Date | Change | By |
| --- | --- | --- |
| 2026-12-20 | Built `preferences.edit` and `preferences.update` (F24, low-data mode only) behind `auth`, with a "My account" group in the sidebar. URIs and names unchanged. | Mehrab (with Claude Code) |
| 2026-11-12 | Initial IA, navigation and full route map (193 routes) for F1–F26. | Emon (with Claude Code) |
| 2026-11-12 | `home` now renders a basic landing page (`resources/views/home.blade.php`) instead of PlannedController. | Emon (with Claude Code) |
| 2026-11-13 | Built `login`, `login.store`, `register`, `register.store`, `logout`, `dashboard` and `preferences.locale` (issue #7). Guest/auth middleware applied to the authentication and session groups in `routes/modules/account.php`; URIs and names unchanged. | Emon (with Claude Code) |
| 2026-11-13 | Built the F20 routes (`jobs.index`, `jobs.show`, `farmer.jobs.*`) with `FarmJobController`; URIs and names unchanged. **Removed `farmer.jobs.destroy`** and **added `farmer.jobs.close`** (`PATCH /farmer/jobs/{job}/close`): jobs are closed, not deleted, so F21 applications and bookings can keep referencing them. `/farmer/jobs/*` is behind `auth`; the Farmer role and ownership are checked by `FarmJobPolicy`. | Mehrab (with Claude Code) |
| 2026-11-13 | Built the F1 routes (`farmer.listings.*`, `marketplace.index`, `marketplace.show`) with `Farmer\CropListingController` and `MarketplaceController`; URIs and names unchanged. **Added `crop-listing-photos.show`** (`GET /crop-listing-photos/{photo}/{variant}`): listing photos are private files and this route checks the listing's visibility on every request. `/farmer/listings/*` is behind `auth`; the Farmer role and ownership are checked by `CropListingPolicy`; per account, 10 new listings and 30 changes per minute. After publishing, the farmer lands on `farmer.listings.show`, which links to the public page. Cart and offer buttons on `marketplace.show` post to the still-planned `cart.items.store` and `marketplace.offers.store`. | Emon (with Claude Code) |
| 2026-11-13 | Built the F6 routes (`cattle.index/create/store/show/edit/update/destroy`) with `CattleController`; URIs and names unchanged. `cattle.destroy` **archives** (sets `archived_at`) and `cattle.update` with `operation=restore` brings it back; nothing is deleted. **Added** `cattle.photo` (private photos, owner only) and `cattle.health-history.create/store/edit/update` (`CattleHealthEntryController`). All behind `auth`; the Farmer role and ownership are checked by `CattlePolicy`. Per account, 10 registrations and 30 other changes per minute. The F7–F10 and F18 routes are unchanged and still planned; the cattle profile links to them with a "Planned" label. | Emon (with Claude Code) |
| 2026-11-14 | Built the F25 routes `seller.products.*` (`Seller\AgriculturalProductController`), `shop.index` and `shop.show` (`ShopController`); URIs and names unchanged. **Added `shop.photo`** (`GET /shop/products/{product}/photo/{variant}`): product photos are private files and this route checks the product's visibility on every request. `/seller/products/*` is behind `auth`; the seller role and ownership are checked by `AgriculturalProductPolicy`; per account, 10 new products and 30 changes per minute. `shop.offers.store` (F3) and `seller.orders.*` (needs F5's Order model) are unchanged and still planned; the product page shows disabled cart and offer buttons with an explanation. | Jarif (with Claude Code) |
| 2026-11-14 | Built the F11 routes `market-prices.index` (`MarketPriceController`) and `contributor.prices.index/create/store` (`Contributor\MarketPriceController`); URIs and names unchanged. `/contributor/prices/*` is behind `auth`; the contributor role is checked by `MarketPricePolicy`; 20 new prices per minute per account. `contributor.prices.edit/update` and the **new** `contributor.prices.destroy` (`DELETE /contributor/prices/{price}`, which withdraws an entry: soft delete with a reason, never erased) are built too. `market-prices.compare` (F13), `market-prices.trends` (F14) and `markets.*` (F12) are still planned. | Jarif (with Claude Code) |
| 2026-11-14 | Built the F15 routes (`guidance.soil.index/create/store/show`) with `SoilGuidanceController`; URIs and names unchanged. **Added `guidance.soil.retry`** (`POST /guidance/soil/{record}/retry`: try a failed request again with the same saved observations) and **`guidance.soil.photo`** (`GET /guidance/soil/{record}/photo`: the soil photo is a private file, owner only). All behind `auth`; the Farmer role and ownership are checked by `SoilGuidanceRecordPolicy` (another farmer gets 404). Each new request and each retry calls the Gemini API, so they are limited per account to 5 new requests and 6 retries per minute. The F16 and F17 guidance routes and the `health.index` hub are unchanged and still planned; farmers reach F15 from a dashboard card. | Mehrab (with Claude Code) |
| 2026-11-15 | Built `health.index` (`GET /health`, public) as a view route (`Route::view`, `resources/views/health/index.blade.php`): a hub linking to F15 soil guidance, F18 vet directory and F19 treatments, with F16 and F17 shown as "Coming soon" until built. URI and name unchanged. | Mehrab (with Claude Code) |
| 2026-12-02 | Built the F16 routes (`guidance.crop-health.index/create/store/show`) with `CropHealthController`; URIs and names unchanged; all F16 routes are now behind `auth`, with the Farmer role and ownership checked by `CropHealthRecordPolicy`. **Added `guidance.crop-health.retry`** (`POST /guidance/crop-health/{record}/retry`: try a failed check again with the same saved answers and photo), **`guidance.crop-health.photo`** (`GET /guidance/crop-health/{record}/photo`: the private crop photo, owner only) and **`guidance.crop-health.treatment`** (`POST /guidance/crop-health/{record}/treatment`: opens the F19 treatment form with the crop and the farmer's description filled in; F19 unchanged). Corrected the §5.6 route count to 35. | Sajedul (with Claude Code) |
| 2026-12-03 | Built the F2 routes (`bulk-requests.index/create/store/show/close`, `bulk-requests.bids.store/accept`) with `BulkRequestController` and `BulkRequestBidController`, behind `auth` and per-account throttles; URIs and names unchanged, no route added or removed. **Access column clarified:** "Buyer" meant the request's owner. Any signed-in account can post a request (IA §2 "any signed-in user can buy"); offers need the Farmer role; `bulk-requests.bids.accept` uses scoped binding, so an offer of another request gives 404. `marketplace.index` now has the F2 search filters. | Emon (with Claude Code) |
| 2026-12-03 | Built the F8 routes `cattle.family-tree` and `cattle.parents.update` with `LineageController`, moved behind `auth` (they were outside it) with the F6 change throttle on the PUT; URIs and names unchanged, no route added or removed. The F6 profile's "Family tree" link lost its Planned badge automatically. | Emon (with Claude Code) |
| 2026-12-04 | Built the F3 routes `marketplace.offers.store`, `shop.offers.store` and `negotiations.index/show/counter/accept/reject` with `NegotiationController`, behind `auth` with per-account throttles (10 new offers and 30 replies per minute); URIs and names unchanged. **Added `negotiations.withdraw`** (`POST /negotiations/{negotiation}/withdraw`): the author of the latest proposal takes it back, which closes the negotiation (F3 spec §7). `negotiations.reject` is the "Decline offer" reply. The marketplace and shop product pages post real bulk offers; the F5 cart buttons stay planned. A "Price negotiations" card on the dashboard links to `negotiations.index`. | Emon (with Claude Code) |
| 2026-12-05 | Built the F5 routes `cart.*`, `checkout.show/store`, `orders.index/show/cancel` (`CartController`, `CheckoutController`, `OrderController`) and the received-order routes `farmer.orders.*` (crop orders) and `seller.orders.*` (farm-supply orders, F25) with `ReceivedOrderController`, all behind `auth` with per-account throttles; URIs and names unchanged, no route added or removed. **`checkout.show/store` are now shared with F4:** F5 uses them for the goods review and confirmation (query `seller`+`catalog`, `award` or `agreement`); F4 will add delivery choice and costs to the same page. The marketplace and shop pages post real "Add to cart" forms; F2 award receipts and F3 agreements link to "Review order" / "View order"; the dashboard links to purchases and received orders. `payments.*` (F26) are still planned. | Emon (with Claude Code) |
| 2026-12-05 | Built the F9 routes `breeding-check.create` and `breeding-check.store` with `BreedingCheckController`, behind `auth` (the POST: Farmer role, 30 per minute); URIs and names unchanged, no route added or removed. The F6 profile's "Breeding check" link now preselects the cow (`?cattle=`) and lost its Planned badge. F7's service routes (`cattle.inseminations.*`, `agent.*`) are still planned: when built, the service form must run the same check (`BreedingCheckService::confirmForRecording`). | Emon (with Claude Code) |
| 2026-12-04 | Built the F17 routes `guidance.animal-health.index/create/store/show` with `AnimalHealthController`; URIs and names unchanged. **Added `guidance.animal-health.retry`** (`POST …/{record}/retry`: try a failed check again with the same saved answers, 6 per minute), **`guidance.animal-health.treatment`** (`POST …/{record}/treatment`: opens the existing F19 form `treatments.create` with the animal name and the farmer's own description filled in; saves nothing) and **`guidance.animal-health.photo`** (`GET …/{record}/photo`: the animal photo is a private file, owner only). `store` is limited to 5 per minute. All behind `auth`; the Farmer role and ownership are checked by `AnimalHealthRecordPolicy` (another farmer gets 404). These routes sit next to F16's in `routes/modules/health.php`, so expect a text conflict with F16 PR #47 (keep both blocks). | Sajedul (with Claude Code) |
| 2026-12-05 | Built the F21 routes `jobs.applications.store`, `farmer.jobs.applications.index/update`, `farmer.jobs.bookings.store`, `worker.applications.index/update`, `worker.groups.*` and `bookings.index/show` (`JobApplicationController`, `WorkerGroupController`, `BookingController`), all behind `auth`; URIs and names unchanged. **Added** `farmer.jobs.applications.show` and `worker.applications.show` (one application with its negotiation history), and `worker.groups.members.store`, `worker.groups.members.destroy` and `worker.groups.membership.update` (invite, remove or leave, accept an invitation). Applying and inviting are throttled (10 per minute). The two `{job}/applications/{application}` routes and the member delete use scoped bindings (an id from another job or group is 404). `bookings.cancel` **stays planned**: cancelling is outside F21's agreed scope. | Mehrab (with Claude Code) |
| 2026-12-05 | Built the F12 routes `markets.index`, `markets.map` and `markets.show` with `MarketLocationController`; URIs and names unchanged, no route added or removed. `markets.show` now only matches numeric ids. All three are public, 30 pages a minute per visitor (`throttle:30,1,markets-distance`). Links: Market prices → Nearby markets, and between the list and the map (no home page or header link, Jarif's decision). | Jarif (with Claude Code) |
| 2026-12-05 | Built the F22 routes `complaints.index/create/store/show` (`ComplaintController`) and `admin.complaints.index/show/update` (`Admin\ComplaintController`), all behind `auth`; URIs and names unchanged, no route added or removed. `complaints.store` is limited to 10 per minute. These are the first built `/admin` routes; the rest of the administration area stays planned. Links: "Report a problem" on the job page (its farmer), application pages and booking pages; "My complaints" on the jobs page; an administrator card on the dashboard. | Mehrab (with Claude Code) |
| 2026-12-06 | Issue #71 (Jarif): **added 8 routes** for special products, an addition to F11: `contributor.special-products.index/create/store/edit/update/destroy` (`Contributor\SpecialProductController`, behind `auth`, role and ownership checked by `SpecialProductPolicy`; 10 new per minute and per day, 30 changes per minute; `destroy` withdraws) and the public `special-products.show` and `special-products.photo` (`SpecialProductController`). `home` now uses `HomeController` instead of `Route::view` (URI and name unchanged) to show the "আজ বাজারে" news slider. Links: dashboard contributor card and My market prices → My special products; breaking special products appear on `home`, `market-prices.index`, `marketplace.index` and `markets.show`. | Jarif (with Claude Code) |
| 2026-12-08 | Built the F13 route `market-prices.compare` with `PriceComparisonController`; URI and name unchanged, no route added or removed. Public, 30 pages a minute per visitor in its own allowance (`throttle:30,1,market-price-compare`), because it may call OSRM and Nominatim like F12. Links: a "Compare markets" button and a link on each row of `market-prices.index`; from each comparison row to `markets.show` and to that market's prices on `market-prices.index`. Forms and buttons on the page end in `#results`. | Jarif (with Claude Code) |
| 2026-12-09 | Signed-in navigation moved from the header into an app shell sidebar grouped by role (§3), and create/edit pages open as popups on wide screens. UI only: no route added, removed or renamed; every URI still opens as a full page. | Emon (with Claude Code) |
| 2026-12-18 | Built the F14 route `market-prices.trends` with `PriceTrendController`; URI and name unchanged, no route added or removed. Public. Links: a "Price trends" button and a "Price trend" link on each row of `market-prices.index`, and a "Price trend" link for each market on `market-prices.compare`. The form ends in `#results`. | Jarif (with Claude Code) |
| 2026-12-19 | Built F4 on the F5 routes; no route added, removed or renamed. `checkout.show` takes `delivery` and `district` and shows every cost, `checkout.store` saves them with the order, and `orders.*`, `farmer.orders.*` and `seller.orders.*` show them. | Jarif (with Claude Code) |
| 2026-12-20 | `checkout.show` also takes `items[]`, the ticked cart lines of one seller; `cart.show` sends it. `cart.show?preview=1` returns only the small window under the header's cart icon. No route added, removed or renamed. | Jarif (with Claude Code) |
| 2026-12-20 | Built the F26 routes `payments.*` with `PaymentController`; URIs and names unchanged. **Added 1 route:** `payments.check` ("Check again"). | Jarif (with Claude Code) |
| 2026-12-20 | Built the F21 route `bookings.cancel` with `BookingController`; URI and name unchanged. **Added 2 routes:** `bookings.completion.store` and `bookings.completion.update` (report and confirm finished work, issue #119). | Mehrab (with Claude Code) |
