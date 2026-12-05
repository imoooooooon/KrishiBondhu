# Third-party packages, APIs, and services

The course requires recording every significant third-party package, API, dataset, or service and its purpose.
Packages that implement a major assessed feature need **faculty approval before use**.
Add a row in the same PR that introduces the dependency.

| Name | Version / constraint | Type | Purpose | Added by | Faculty approval needed? |
| --- | --- | --- | --- | --- | --- |
| laravel/framework | ^13.0 | Composer (runtime) | MVC framework | Setup | No (framework) |
| laravel/tinker | ^3.0 | Composer (runtime) | Interactive console for development | Setup | No |
| laravel/pint | ^1.27 | Composer (dev) | PHP code formatting | Setup | No |
| phpunit/phpunit | ^12.5 | Composer (dev) | Automated tests | Setup | No |
| mockery/mockery, fakerphp/faker, nunomaduro/collision | see composer.json | Composer (dev) | Test doubles, fake test data, readable test errors | Setup | No |
| MySQL | 8.4 LTS | Database | Application data | Setup | No |
| GitHub Actions (actions/checkout, shivammathur/setup-php) | v7 / v2 | CI | Automated checks on PRs | Setup | No |
| Inter Tight (via @fontsource-variable/inter-tight 5.3.0) | variable, latin | Font (self-hosted, `public/fonts/`) | Latin UI typeface | Design system | No (SIL OFL 1.1) |
| Li Ador Noirrit (Lipighor) | Unicode Regular, SemiBold, Bold | Font (committed, `public/fonts/li-ador-noirrit/`) | Primary Bangla UI typeface | Design system | No. Used with permission from Lipighor (obtained by Emon, 2026-11-12); keep the footer credit "ওয়েবফন্ট- lipighor.com" |
| Noto Sans Bengali (via @fontsource-variable/noto-sans-bengali 5.3.0) | variable, bengali | Font (self-hosted, committed) | Bangla fallback typeface | Design system | No (SIL OFL 1.1) |
| Lucide icons (lucide-static 1.63.0) and Lucide Lab `cow-head` (@lucide/lab 0.7.0) | SVG paths copied | Icons (`components/ui/icon.blade.php`) | UI line icons | Design system | No (ISC) |
| brick/math | installed with laravel/framework (see composer.lock) | Composer (runtime, already a Laravel dependency) | Exact decimal comparison of crop quantities and prices in F1 validation (no float rounding) | Emon (F1) | No (general maths library, not an assessed feature) |
| PHP GD extension | bundled with PHP 8.4 | PHP extension (`extension=gd`; added to CI) | Decode, resize and re-encode crop listing photos, which strips metadata (F1) | Emon (F1) | No (part of PHP) |
| Unsplash photos (17 crop photos in `CropListingDemoSeeder`; 12 cattle photos in `database/seeders/data/cattle-demo-fixtures.php`, credits in [demo-assets.md](demo-assets.md)) | downloaded from images.unsplash.com when the demo runs; cached privately, not committed | Demo images (development only) | Example photos for the F1 demo listings and F6 demo cattle | Emon (F1, F6) | No ([Unsplash License](https://unsplash.com/license): free use, no attribution required). **Delete the demo data before release.** |
| Gemini API (Google), Interactions API, model `gemini-3.5-flash-lite` by default (`GEMINI_MODEL`) | REST over HTTPS with Laravel's built-in HTTP client; no SDK or Composer package | External AI service (key in each member's own `.env` as `GEMINI_API_KEY`, never committed) | Writes the general soil-care and fertilizer guidance for F15 from the farmer's observations and optional photo, and the preliminary crop health guidance for F16 from the farmer's description and required crop photo. Only `App\Services\GeminiClient` calls it. Requests are sent with `store: false`. On the free tier Google may use the content to improve its products, so no name, phone number or account detail is sent. | Mehrab (F15); reused by Sajedul (F16) | **Yes, pending.** It is the AI service planned in SRS §2.5(c), which says the team will confirm the approach with the faculty. Confirm before the F15 and F16 demos. |
| Gemini API (Google), reused for F17 (same Interactions API and default model as F15; no new package) | REST over HTTPS through the unchanged `App\Services\GeminiClient`; no SDK or Composer package | External AI service (the same `GEMINI_API_KEY` in each member's own `.env`) | Writes the preliminary animal health guidance for F17 from the ticked signs, the farmer's description and an optional photo, **only for non-emergency checks**. `store: false`. No name, phone, email, account id or animal name/tag is sent. **No custom model, CNN or model training is used.** | Sajedul (F17) | **Yes, pending**, the same open question as the F15 row above. Five real F17 requests were made once on 2026-12-04 for local verification (see the F17 feature doc §21). |

No CSS/JS framework is used (Bootstrap from the SRS draft was replaced by the design system).

Planned in the SRS but **not added yet** (each needs a team decision; confirm with faculty where the SRS says so):
Leaflet + OpenStreetMap (maps), Azure AI Speech (Bangla voice),
SSLCommerz sandbox (test payments), alwaysdata (hosting).
