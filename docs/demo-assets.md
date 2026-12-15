# Demo assets and credits

Photos used **only by the local demo data** (`php artisan db:seed --class=CropListingDemoSeeder`, `php artisan db:seed --class=BulkRequestDemoSeeder` (re-uses the F1 potato photos), `php artisan db:seed --class=AgriculturalProductDemoSeeder`, `php artisan kb:demo-cattle seed`).
They are free photos from [Unsplash](https://unsplash.com), used under the [Unsplash License](https://unsplash.com/license)
(free use, attribution appreciated but not required). They are downloaded from Unsplash's image CDN when the demo runs,
cached privately on your computer (`storage/app/private/demo/`), and never committed to Git.

The names, ages, breeds, parents and health notes in the demo are **fictional**. They say nothing about the animals in
the photos. **Remove all demo data before release** (`php artisan kb:demo-cattle cleanup --apply`; F1 demo listings
can be removed by their demo farmers).

## Demo accounts

All demo accounts use the password `password`. `php artisan db:seed --class=DemoSeeder` creates them all.

| Mobile (login) | Account | Roles | Demo data |
| --- | --- | --- | --- |
| 01700000001 | Karim Mia | farmer | F9 breeding-check demo (Moni, Sultan, Badshah), F1 listings, F2 Bogura potato lot and offers, F3 red potato lot (bulk offers) and a compost offer to Mitu, F5 12.5 kg lot for the live order walkthrough, F6 cattle, F15 guidance, F18 visit requests, F19 treatments and reminders, F20 jobs |
| 01700000002 | Salma Khatun | farmer, worker | F1 listings (one hidden), F3 onion lot (bulk offers, countered Tania), F5 tomato lot with received orders in every status, F2 potato lots (one hidden) and the walkthrough offer to send by hand, F6 cattle, F15 guidance (one failed request), F18 visit requests, F19 treatments, F20 jobs |
| 01700000003 | Rafiq Islam | worker | F20 job search; F22: booked on Karim's "Harvest Aman rice" job, to report a problem with |
| 01700000004 | Abdul Hamid | farmer | F1 listings, F2 lots above the price filter and mixed, a selected offer, F6 cattle, F15 guidance, one declined F18 request |
| 01700000005 | Nasrin Akter | farmer, buyer | F1 listings, F3 agreement with Karim and the supply walkthrough, F5 completed gypsum order and the last-bags purchase, F2 tonne lot and her own bulk request (cannot offer on it), no cattle (empty state) |
| 01700000006 | Tania Rahman | buyer | F3 live walkthrough and her turn with Salma; F5 live order walkthrough and placed, processing and cancelled orders; F2 bulk requests: the open walkthrough (Karim offered), one with a selected offer, one closed, one expired |
| 01700000007 | Dr. Farhana Yasmin | veterinarian | F18 listed vet, Dhaka (cattle, goats), pending/accepted/declined requests |
| 01700000008 | Dr. Anisur Rahman | veterinarian | F18 listed vet, Bogura (cattle, poultry) |
| 01700000009 | Dr. Shirin Sultana | veterinarian | F18 vet profile that is not listed |
| 01700000010 | Jamal Uddin | price contributor | F11 prices for Kawran Bazar and Jatrabari, one corrected and one withdrawn |
| 01700000011 | Rina Begum | price contributor | F11 prices for Mohasthan Hat |
| 01700000012 | Rahim Krishi Bitan | seller | F25 products in Savar (one out of stock, one hidden) |
| 01700000013 | Mitu Agro Store | seller | F25 products in Bogura, several with bulk offers; F3 offer from Karim waiting for her; F5 gypsum (4 bags left) and a completed order |
| 01700000014 | Demo Administrator | administrator | F22: reviews and answers job complaints at `/admin/complaints`. Demo data only: the administrator role is never offered at sign-up |

The F11 prices, F15 guidance texts, F18 requests and F19 treatment notes are fictional examples, not real market data
or veterinary or agronomic advice. The F15 answers were written by hand and are saved with `ai_model` `demo-seeder`,
so they are never presented as real Gemini output.

## F6 demo cattle (accessed 13 November 2026)

| Fixture | Unsplash photo | Photographer |
| --- | --- | --- |
| A-01 Moni | [490-753Sa6c](https://unsplash.com/photos/490-753Sa6c) | Tino Rischawy |
| A-02 Raja | [bCiXtXP8Jfs](https://unsplash.com/photos/bCiXtXP8Jfs) | Brad R |
| A-03 Chhoto (calf) | [0T4QkPg0k7Y](https://unsplash.com/photos/0T4QkPg0k7Y) | Teagan Turner |
| A-04 লালী | [y0dSeflqUWo](https://unsplash.com/photos/y0dSeflqUWo) | Anand Thakur |
| A-05 (tag T-05) | [C7Ot7E1Jvjw](https://unsplash.com/photos/C7Ot7E1Jvjw) | Vinícius Costa |
| A-06 Bulbuli (archived) | [Zv4CKvXe-A8](https://unsplash.com/photos/Zv4CKvXe-A8) | Andrei R. Popescu |
| B-01 Shada | [psnkLaX2wbA](https://unsplash.com/photos/psnkLaX2wbA) | Sunnie-Lee Davison |
| B-02 Kalo | [bX03VSFcOxI](https://unsplash.com/photos/bX03VSFcOxI) | Francesco Ungaro |
| B-03 Baby | [YMiBhFC8GQY](https://unsplash.com/photos/YMiBhFC8GQY) | Clara Metivier Beukes |
| B-04 Lalbanu | [uumZxpJQRmI](https://unsplash.com/photos/uumZxpJQRmI) | Giordano Rossoni |
| C-01 (tag H-1) | [pC6VTUligkU](https://unsplash.com/photos/pC6VTUligkU) | Andrei R. Popescu |
| C-02 Dui Bon | [BfwqkjSMzoE](https://unsplash.com/photos/BfwqkjSMzoE) | Riccardo Vicidomini Varotto |
| A-07 Sultan (F8, same photo as A-02) | [bCiXtXP8Jfs](https://unsplash.com/photos/bCiXtXP8Jfs) | Brad R |
| A-08 Badshah (F9, same photo as A-02) | [bCiXtXP8Jfs](https://unsplash.com/photos/bCiXtXP8Jfs) | Brad R |

Each photo was checked by hand: it shows cattle, has no people, and is a free photo (not Unsplash+).

## F9 breeding check (Karim, 01700000001)

`php artisan kb:demo-cattle seed` also adds **A-08 Badshah**, a young bull whose father is Sultan (A-07) and whose mother is
not recorded, and links him once (a link you clear by hand is not put back). The command prints the check's URL
(`/breeding-check?cattle={Moni's id}`; the "Breeding check" link on Moni's profile goes there too).

| Cow × sire | Expected result |
| --- | --- |
| A-01 Moni × A-08 Badshah | **Recorded relationship found**: Sultan appears in both families (Moni's father and mother's father; Badshah's father), and **some family records are missing** (Badshah's mother, and older slots on both sides) |
| A-01 Moni × A-07 Sultan | **Recorded relationship found**: the proposed bull is Moni's father (and her mother's father) |
| A-01 Moni × external `DEMO-SEMEN-09` | **Family records are incomplete**: the sire has no linked family record |

A fully recorded pair with no relationship (the clean result) needs 28 ancestors; it is shown by the automated tests
(`tests/Feature/BreedingChecks`), not by the demo herd. Nothing is saved by a check. There is no insemination agent demo:
agents and services come with F7.

## F8 demo family (Karim, 01700000001)

`php artisan kb:demo-cattle seed` links Karim's demo cattle once, through the same rules as the family tree page.
A parent you change or clear by hand is never put back by a later run. The links are fictional.

| Animal | Mother | Father |
| --- | --- | --- |
| A-03 Chhoto (calf, the example to open) | A-01 Moni (linked) | External reference: "Demo semen batch S-018 (upazila AI centre)" |
| A-01 Moni | A-06 Bulbuli (linked, archived) | A-07 Sultan (linked) |
| A-06 Bulbuli (archived) | not recorded | A-07 Sultan (linked): Sultan appears twice in Chhoto's tree |
| A-04 লালী | her F6 text (external) | A-02 Raja (linked; estimated age, so the age order is not verified) |
| A-05 (tag T-05) | not recorded | not recorded |

The command prints the family tree link for Chhoto (`/cattle/{id}/family-tree`).

## F3 demo negotiations

`php artisan db:seed --class=NegotiationDemoSeeder` (also part of `DemoSeeder`, after the F1 and F25 seeders) adds
two bulk-offer lots and three negotiations through the real services. Every fixture has a fixed token
(`f3de0000-…`), so a second run adds nothing; replies are added only when their negotiation is created, so a reply
you make by hand is never repeated. The photos are copies of the F1 demo potato and onion photos. The seeder prints
the URLs; ids differ per database.

| Fixture | Owner | Public terms | Owner-only setting |
| --- | --- | --- | --- |
| Potato — Cardinal (red), Kalai, Joypurhat | Karim (01700000001) | 400 kg at ৳40/kg, bulk offers from 50 kg | lowest bulk price ৳32/kg |
| Red onion — Taherpuri, Shibganj, Bogura | Salma (01700000002) | 900 kg at ৳58/kg, bulk offers from 100 kg | lowest bulk price ৳50/kg |
| Organic compost (vermicompost) | Mitu (01700000013), F25 demo product, only read | 60 bags at ৳450/bag, from 10 bags | ৳400/bag (set by the F25 seeder) |
| Boro rice seed — BRRI dhan28 | Mitu (01700000013), F25 demo product, only read | 350 kg at ৳70/kg, from 50 kg | ৳64/kg (set by the F25 seeder) |

The owner-only prices are fictional demo settings. They appear only on the owner's own pages and here, never on a
buyer's page.

| Negotiation | State after seeding | What it shows |
| --- | --- | --- |
| Tania ↔ Salma, red onion, 300 kg | Tania offered ৳52, Salma countered ৳55 | Tania's "Your turn" (her inbox and dashboard) |
| Nasrin ↔ Karim, red potato, 200 kg | Nasrin offered ৳36, Karim countered ৳38, Nasrin accepted | an agreement (Completed tab); two buyers on the same stock |
| Karim ↔ Mitu, compost, 20 bags | Karim offered ৳420 | a farmer buying a farm supply; Mitu's "Your turn" |

**Live walkthrough (spec §20), not seeded:** sign in as Tania (01700000006) and open Karim's red potato from the
marketplace. Try 49 kg (refused: bulk offers start at 50 kg), then ৳31 (refused with a message that does not show the
minimum), then send 100 kg at ৳35. Sign in as Karim in a second browser profile, open **My negotiations → Your turn**
and counter ৳37. Back as Tania, the thread shows 100 kg × ৳37 = ৳3,700; accept. Both see the same agreement; the
listing still shows ৳40/kg and 400 kg. An agreement never blocks a new offer, so the walkthrough can be repeated.
**Supply walkthrough:** sign in as Nasrin (01700000005), open Mitu's BRRI dhan28 seed in Farm supplies and offer, for
example, 100 kg at ৳66; Mitu answers from her own inbox.

## F5 demo orders

`php artisan db:seed --class=OrderDemoSeeder` (also part of `DemoSeeder`, after the F1, F2, F3 and F25 seeders) adds
two lots, one product and four orders through the real cart and checkout, so every stock number adds up. Every
fixture has a fixed token (`f5de0000-…`): a second run changes nothing, so an order you cancel or move on by hand is
never undone and stock is never "reset". The seeder prints the URLs; ids differ per database.

| Fixture | Owner | Start | Purpose |
| --- | --- | --- | --- |
| Potato — Diamant (12.5 kg lot), Kalai, Joypurhat | Karim (01700000001) | 12.500 kg at ৳40/kg | the live walkthrough (no seeded orders) |
| Tomato — local (F5 demo), Shibganj, Bogura | Salma (01700000002) | 200 kg at ৳45/kg, 185 kg after seeding | the seeded orders |
| Gypsum fertilizer (F5 demo) | Mitu (01700000013) | 5 bags at ৳600/bag, 4 after seeding | buying the last units of a farm supply |

| Order | State after seeding | What it shows |
| --- | --- | --- |
| Tania, 10 kg tomato | placed | Salma's "Start processing"; Tania can still cancel |
| Tania, 5 kg tomato | processing | Tania can no longer cancel |
| Tania, 3 kg tomato | cancelled | the 3 kg went back to Salma's lot |
| Nasrin, 1 bag gypsum | completed | a farmer buying a farm supply; the full timeline |

**Live walkthrough (spec §20):** as Tania (01700000006) open Karim's 12.5 kg lot, add 2.5 kg, open **Cart → Review
this order** (৳100.00 goods subtotal) and **Confirm order**. Karim (01700000001, second browser profile) sees 10 kg in
his listing and the order under **Orders received**. Tania cancels it from the order page: 12.5 kg again. Place a
second order; as Karim choose **Start processing**; Tania's open tab can no longer cancel. As Salma open the copied
order URL: "not found". **Supply:** as Nasrin (01700000005) buy the last 4 gypsum bags: the product shows "out of
stock". **Bulk sources:** Tania's F2 "Offer selected (Tania chose Hamid)" request and Nasrin's F3 agreement with
Karim (red potato) each have **Review order**; after confirming they show **View order**.

## F1 demo crop listings

The 17 crop photos are listed with their Unsplash page ids in `database/seeders/CropListingDemoSeeder.php`
(photo pages: `https://unsplash.com/photos/{id}`).

## F25 demo products (accessed 15 November 2026)

The 10 product photos are listed with their Unsplash page ids in `database/seeders/AgriculturalProductDemoSeeder.php`
(photo pages: `https://unsplash.com/photos/{id}`). Each was checked by eye: it shows the product or something close to
it (for example a generic sprayer or oil bottle, not the exact product), has no faces, and is a free photo (not Unsplash+).

## Special products and "আজ বাজারে" (issue #71)

There is **no seeder** for special products: the slider only shows real database entries, so a demo needs them to be
recorded through the normal form (`/contributor/special-products/create`) by a market price contributor (for
example Jamal Uddin, 01700000010). Examples Jarif planned for the faculty demo:

| Headline | Product, price | Market |
| --- | --- | --- |
| মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ! | Hilsa, 30 kg, price per piece | Mawa Ghat |
| ৳৫০০০ কেজি দরে উটের মাংস! | Camel meat, ৳5,000 per kg (use an invented shop name in the story, not a real shop) | Shyambazar |

These are **demonstration examples entered by hand, not real market reports**: withdraw them after the demo. Use
your own photos, or a free photo you are allowed to use, credited here with its link and photographer. A special
product is breaking news for 3 days after the day it is seen, and can only be recorded for today or yesterday, so
record the examples on the day of the demo or the day before.

The price slides ("king", "cheapest", "biggest change", "tomorrow's guess") use **today's** F11 prices (Dhaka date).
For a demo, record a few prices on the day: one product at two or three markets with different prices, the same
product at one market on two days, and one estimate for tomorrow. The crop lot and farm job slides use the F1 and
F20 demo data.
