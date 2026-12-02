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
| 01700000001 | Karim Mia | farmer | F1 listings, F2 Bogura potato lot and offers, F6 cattle, F15 guidance, F18 visit requests, F19 treatments and reminders, F20 jobs |
| 01700000002 | Salma Khatun | farmer, worker | F1 listings (one hidden), F2 potato lots (one hidden) and the walkthrough offer to send by hand, F6 cattle, F15 guidance (one failed request), F18 visit requests, F19 treatments, F20 jobs |
| 01700000003 | Rafiq Islam | worker | none: searches F20 jobs |
| 01700000004 | Abdul Hamid | farmer | F1 listings, F2 lots above the price filter and mixed, a selected offer, F6 cattle, F15 guidance, one declined F18 request |
| 01700000005 | Nasrin Akter | farmer, buyer | F1 listings, F2 tonne lot and her own bulk request (cannot offer on it), no cattle (empty state) |
| 01700000006 | Tania Rahman | buyer | F2 bulk requests: the open walkthrough (Karim offered), one with a selected offer, one closed, one expired |
| 01700000007 | Dr. Farhana Yasmin | veterinarian | F18 listed vet, Dhaka (cattle, goats), pending/accepted/declined requests |
| 01700000008 | Dr. Anisur Rahman | veterinarian | F18 listed vet, Bogura (cattle, poultry) |
| 01700000009 | Dr. Shirin Sultana | veterinarian | F18 vet profile that is not listed |
| 01700000010 | Jamal Uddin | price contributor | F11 prices for Kawran Bazar and Jatrabari, one corrected and one withdrawn |
| 01700000011 | Rina Begum | price contributor | F11 prices for Mohasthan Hat |
| 01700000012 | Rahim Krishi Bitan | seller | F25 products in Savar (one out of stock, one hidden) |
| 01700000013 | Mitu Agro Store | seller | F25 products in Bogura, several with bulk offers |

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

Each photo was checked by hand: it shows cattle, has no people, and is a free photo (not Unsplash+).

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

## F1 demo crop listings

The 17 crop photos are listed with their Unsplash page ids in `database/seeders/CropListingDemoSeeder.php`
(photo pages: `https://unsplash.com/photos/{id}`).

## F25 demo products (accessed 15 November 2026)

The 10 product photos are listed with their Unsplash page ids in `database/seeders/AgriculturalProductDemoSeeder.php`
(photo pages: `https://unsplash.com/photos/{id}`). Each was checked by eye: it shows the product or something close to
it (for example a generic sprayer or oil bottle, not the exact product), has no faces, and is a free photo (not Unsplash+).
