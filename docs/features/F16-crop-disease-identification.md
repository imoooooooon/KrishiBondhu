# F16: Crop Disease Identification

- **SRS requirement:** R16 — Farmers can get guidance about possible crop diseases and pests.
- **Owner:** Mir Mohammad Sajedul Islam (`sajedul/f16-crop-disease`, PR #47). Assignment still to be confirmed by
  the team in the SRS.
- **Status:** built, tested with a faked AI service, and verified with three live Gemini requests on 2026-12-02
  (see Live verification). The AI instructions were refined afterwards; the refined version has not been live-tested.

## What it does

A farmer describes a sick crop (name, growth stage, which part looks sick, how much of the field is affected, a
description) and adds **one required photo**. The AI service (Google Gemini, through the existing `GeminiClient`)
returns **preliminary guidance, never a confirmed diagnosis**: what can be seen, up to three possible problems
(each with the signs that fit and how to check), safe first steps, prevention, limitations and when to contact an
agriculture officer. The farmer keeps a private history of checks and can start an F19 treatment record from one.

Not part of F16: confirmed diagnosis, confidence scores, pesticide or fertilizer doses, brand names, animal health
(F17), soil guidance (F15).

## How it works (MVC)

| Layer | Class / file | Job |
| --- | --- | --- |
| Model | `CropHealthRecord` | One check. Status `pending → processing → completed / failed`; `claimAttempt()` and `finishAttempt()` are each one `UPDATE` (compare-and-set on the attempt number, so a late answer cannot overwrite a newer one); retry rules (3 attempts, 30 s cooldown, stuck after 120 s) |
| Policy | `CropHealthRecordPolicy` | Farmer role required (403); only the owner sees a check, its photo, retry and treatment link (404 for other farmers) |
| Request | `StoreCropHealthRequest` | Validation; JPG/PNG photo ≤ 5 MB, ≤ 6000 px per side, ≤ 12 MP; never reads owner, status or result fields |
| Service | `CropHealthService` | `createRecord()` (private photo, duplicate-submit protection with a form token and a unique index), `process()` (claim → Gemini → check the answer → finish), `instructions()`, `prompt()`, `schema()`, `validateGuidance()` |
| Controller | `CropHealthController` | `index`, `create`, `store`, `show`, `retry`, `photo`, `treatment`: coordinates only |
| Views | `resources/views/guidance/crop-health/` | History, form, result page (`public/css/crop-health.css`) |

The AI call runs inside the farmer's request (no queue worker), bounded by `GeminiClient`'s timeout; no database
transaction is open while waiting. The AI answer is untrusted: it is saved only after `validateGuidance()` accepts its
structure, and it is printed with escaped Blade output. If the photo is `unclear` or `not_a_crop`, no possible
problems may be named and the page shows only fixed advice written by the application.

## Routes

`guidance.crop-health.index/create/store/show` (planned routes, now built), plus `retry` (POST), `photo` (GET) and
`treatment` (POST). All behind `auth`; `store` and `retry` are rate limited per account (5 and 6 per minute).
See [IA.md §5.6](../IA.md).

## Integration

- **F19 (treatment history):** "Start a treatment record" (POST, owner only) opens `treatments.create` with only
  `category = crop`, `subject_name` (crop) and `problem` (the farmer's own description) filled in. No AI text is
  copied; notes, dates and status are typed by the farmer. Nothing is saved until the farmer presses Save. F19 code
  is unchanged.
- **Health hub (`/health`, Mehrab's page):** still shows F16 as "Coming soon". Suggested change for its owner: move
  the F16 card from `$planned` to `$areas` with route `guidance.crop-health.create`, and update `HealthHubTest`.
- **Shared code reused without changes:** `GeminiClient`, `AiGuidanceException`, `CropListingPhotoService` (own
  folder `crop-health-photos/` on the private disk; its prune command only scans `crop-listing-photos/`).

## Configuration and demo

1. Check the database first: `php artisan db:show` (the database must be your local `krishibondhu`, host
   `127.0.0.1`), then `php artisan migrate:status --pending`. If the only pending migration is
   `2026_12_01_100000_create_crop_health_records_table`, run `php artisan migrate` (it adds that one table).
   If other migrations are pending, find out whose they are before migrating. Never run `migrate:fresh` or `db:wipe`.
2. In your own `.env` (never committed): `GEMINI_API_KEY=...`; `GEMINI_MODEL` defaults to `gemini-3.5-flash-lite`.
   Without a key every check fails honestly with "The AI guidance service is not set up correctly…" and no request
   is sent.
3. Sign in as a farmer and open **`/guidance/crop-health/create`** directly (the health hub at `/health` still shows
   F16 as "Coming soon" until its owner links it). Add a clear photo of a sick leaf and save. The result page shows
   the guidance; "Try again" appears after a failure; "Start a treatment record" opens the F19 form. The farmer's
   history is at `/guidance/crop-health`.
4. Tests: `php artisan test tests/Feature/CropHealth` (the AI service is always faked).

## Live verification (2026-12-02)

Three real requests through the F16 code (`CropHealthService::createRecord()` + `process()`) for a local test-only
farmer, model **`gemini-3.5-flash-lite`**, Interactions API `v1beta`:

| Test | HTTP | Interaction | Time | Result |
| --- | --- | --- | --- | --- |
| Potato late blight photo, English | 200 | completed | 4.08 s | Passed our checks; named *Late blight* first (matches the photo), then early blight and a nutrient problem |
| Same photo, Bangla | 200 | completed | 3.83 s | Passed our checks; fluent simple Bangla, but named the top problem "মরিচা রোগ বা লেট ব্লাইট" (মরিচা = rust, a different disease) |
| Generated non-crop image | 200 | completed | 2.62 s | `photo_quality = not_a_crop`, no possible problems; the page showed only the application's fixed advice |

Verified: real image input is accepted, the nested `possible_problems` schema is accepted, every answer passed
`validateGuidance()`, records went `pending → processing → completed` on the first attempt. In the browser: completed
English and Bangla result pages, the private photo through the owner-only route, the F19 treatment-form prefill
(crop, crop name and the farmer's description only; notes and dates empty; nothing saved), light and dark mode, and
390 px phone width without sideways scrolling. GitHub CI ("Laravel checks") passed for the branch at the time of
these tests (PR #47, commit `8bb5546`).

Test photo: "Late blight on potato leaf 2.jpg" by Howard F. Schwartz, Colorado State University,
[Wikimedia Commons](https://commons.wikimedia.org/wiki/File:Late_blight_on_potato_leaf_2.jpg), licence CC BY 3.0 US.
Used only for this local test; not committed.

Setup note (Windows): the first attempt failed with error code `network` because the WinGet PHP had no CA
certificate list (`cURL error 60`). Fixed on the developer's computer by setting `curl.cainfo` and `openssl.cafile`
in `php.ini` to Git for Windows' bundle (`C:/Program Files/Git/usr/ssl/certs/ca-bundle.crt`). Certificate
verification stays on; no project code was changed. Teammates on WinGet PHP may need the same two lines.

**After the live tests**, the AI instructions were refined (recognized disease names only, never merge two diseases
into one name, keep the English name in Bangla answers when unsure of the Bangla name, no burning or other hazardous
disposal advice). This refined version is covered by automated tests that the rules are sent, **but it has not been
live-tested**, and instructions cannot guarantee correct answers.

## Limitations (as of 2026-12-02)

- Only three live requests on one disease photo: they prove the integration works, not that the advice is accurate in
  general. The Bangla disease-naming error above shows that real answers can be wrong.
- The checks validate the **shape** of the answer, not whether the advice is correct; the fixed notice says so.
- Faculty approval of the Gemini API is still pending (`docs/third-party.md`).
- The health hub (`/health`, owned by Mehrab) still shows F16 as "Coming soon"; linking it needs its owner.
- Shared site header (not F16): at 1280 px the "Dashboard" button is cut off at the right edge.
- Ownership of F16 is still to be confirmed by the team (SRS row R16 not yet updated).
- Local test data on the developer's database: a test-only farmer account (phone `01799916016`) and five checks.
