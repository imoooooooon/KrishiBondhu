# F17 — Animal Health Guidance (cows and goats)

Owner: Sajedul Islam (`sajedulislam5840`) · Draft PR: [#59](https://github.com/imoooooooon/KrishiBondhu/pull/59) ·
SRS row: R17 / F17 in [srs.md](../srs.md).

> **Living document.** It records what F17 does, why, and how to set it up and demonstrate it. Update it in the same PR
> as any change to F17 behaviour. It states only what has been built and checked; limits are in §20.

## 1. What it does

A farmer describes a sick cow or goat: ticks the signs they can see, says how long it has lasted, how much the animal is
eating and drinking, writes a description and may add one photo. The application then:

1. works out an **urgency** with its own fixed rules (no AI, no photo, no free text);
2. if the signs are an **emergency**, tells the farmer to contact a veterinarian now and **does not ask the AI at all**;
3. otherwise asks the Gemini API for preliminary guidance (possible causes, safe care, warning signs, limitations),
   checks the shape of the answer and shows it, clearly labelled as AI-written;
4. always shows fixed warnings written by the application, and links to the vet directory (F18) and to a treatment
   record form (F19).

**It is guidance, not a diagnosis.** The application's own text never says an animal is safe and never replaces a
veterinarian. The AI is instructed never to name a medicine or dose and never to call the animal safe, but that is an
instruction, not a guarantee (see §11).

Not part of F17: booking a visit (F18 does that), treatment history storage (F19), crop disease (F16), voice input (F23),
poultry, any custom model, **any CNN or model training** (none is used).

## 2. Requirements and scope

| Item | Decision |
| --- | --- |
| Species | Cow and goat only (SRS R17 says cows and goats). Poultry is not offered |
| Who | Signed-in accounts with the Farmer role. Each farmer sees only their own checks |
| Input | 14 fixed signs (checklist), age group, duration, eating, drinking, description (10–2,000 characters), optional name or tag (≤ 60), optional photo (JPG or PNG, ≤ 5 MB) |
| Output | Urgency (rule-based), AI guidance (when allowed), fixed warnings, vet link, treatment-record link |
| Languages | English and Bangla (page text and AI answer) |
| Not clinically validated | The urgency rules are a conservative referral aid based on the sources in §10. No veterinarian has reviewed them |

## 3. Pages and routes (seven)

All are in `routes/modules/health.php`, inside the `auth` group. The Farmer role and ownership are checked by
`AnimalHealthRecordPolicy` (non-farmer → 403, another farmer's record → 404).

| Method | URI | Route name | Page / action |
| --- | --- | --- | --- |
| `GET` | `/guidance/animal-health` | `guidance.animal-health.index` | My animal health checks, newest first, 10 per page |
| `GET` | `/guidance/animal-health/create` | `guidance.animal-health.create` | The form and the emergency checklist |
| `POST` | `/guidance/animal-health` | `guidance.animal-health.store` | Validate, work out urgency, save, then (non-emergency) ask the AI. 5 per minute per account |
| `GET` | `/guidance/animal-health/{record}` | `guidance.animal-health.show` | Result page |
| `POST` | `/guidance/animal-health/{record}/retry` | `guidance.animal-health.retry` | Try a failed check again with the same saved answers. 6 per minute per account |
| `POST` | `/guidance/animal-health/{record}/treatment` | `guidance.animal-health.treatment` | Open the F19 treatment form with the farmer's own words filled in. Saves nothing |
| `GET` | `/guidance/animal-health/{record}/photo` | `guidance.animal-health.photo` | The private animal photo, owner only |

All POST routes are CSRF protected (web middleware group). The health hub (`health.index`) still shows F17 as "Coming soon"; linking it is left to the team leader, so for now open `/guidance/animal-health` directly.

## 4. MVC map

| Layer | File | Job |
| --- | --- | --- |
| Model | `app/Models/AnimalHealthRecord.php` | One check. Form choices, status and retry rules (`claimAttempt`, `finishAttempt`, `canRetry`, `retryRefusal`, `retryWaitSeconds`), `showsAiGuidance()` (the one gate for AI text), `treatmentDraft()` |
| Migration | `database/migrations/*_create_animal_health_records_table.php` | The `animal_health_records` table |
| Views | `resources/views/guidance/animal-health/{create,show,index}.blade.php`, `public/css/animal-health.css` | Form, result, history |
| Controller | `app/Http/Controllers/AnimalHealthController.php` | Coordinates only |
| Form Request | `app/Http/Requests/AnimalHealth/StoreAnimalHealthRequest.php` | Validates the form, including Bangla messages |
| Policy | `app/Policies/AnimalHealthRecordPolicy.php` | Who may use, view, retry, get the photo |
| Service | `app/Services/AnimalHealthUrgencyService.php` | The deterministic urgency rules (§10) |
| Service | `app/Services/AnimalHealthService.php` | Saves the check, writes the AI instructions and prompt, runs the attempt, validates the answer |
| Shared | `app/Services/GeminiClient.php` (unchanged, shared with F15/F16), `app/Services/CropListingPhotoService.php` (unchanged), `app/Exceptions/AiGuidanceException.php` | AI transport and photo handling |
| Factory | `database/factories/AnimalHealthRecordFactory.php` | Test data in every state |
| Tests | `tests/Feature/AnimalHealth/` | AI always faked (§17) |

The view shows, the controller coordinates, the Form Request checks input, the policy checks who, the model holds data and
rules, the services do the work.

## 5. Database schema

Table `animal_health_records` (InnoDB, utf8mb4).

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `farmer_id` | FK → `users`, restrict on delete | Always the signed-in account, never from the form |
| `submission_token` | char(36) | UUID made by the form page; **unique with `farmer_id`** (duplicate submissions, §13) |
| `species` | string(10) | `cow` or `goat` |
| `animal_label` | string(60), null | The farmer's own name or tag. **Never sent to the AI** |
| `age_group` | string(12) | `young`, `adult`, `not_sure` |
| `symptoms` | json | List of fixed codes (§10) |
| `symptom_duration` | string(20) | `today`, `1_3_days`, `4_7_days`, `over_week`, `not_sure` |
| `eating`, `drinking` | string(20) | `normal`, `less`, `not_eating`/`not_drinking`, `not_sure` |
| `description` | text | The farmer's words |
| `photo_path` | string, null | Private disk, name made by the server |
| `locale` | string(5), default `en` | Language the answer is written in (`en`/`bn`), stored with the check |
| `urgency` | string(20), **no default** | `emergency` or `vet_needed` (`monitor` exists in the list but is never produced) |
| `urgency_reasons` | json | Codes of the rules that applied |
| `status` | string(20), default `pending` | `pending`, `processing`, `completed`, `failed`, `skipped` (emergency, no AI) |
| `attempt_count` | tinyint, default 0 | Also the attempt number (§12) |
| `last_attempt_at`, `completed_at` | timestamp, null | |
| `error_code` | string(40), null | One of our own safe codes, never the provider's raw text |
| `guidance` | json, null | The validated AI answer |
| `ai_model` | string(80), null | |

Indexes: unique `(farmer_id, submission_token)`; `(farmer_id, created_at, id)` for the history list.

## 6. Assessment submission

1. `create` makes a fresh `submission_token` for the form (kept after a validation error).
2. `store` validates (`StoreAnimalHealthRequest`): fixed codes only, `symptoms` distinct and no more than the list, the
   description 10–2,000 characters, the photo rules of §7.
3. The urgency is worked out on the **server** from the ticked signs and age group. The form cannot send an urgency.
4. `AnimalHealthService::createRecord` saves the check (status `pending`, or `skipped` for an emergency), then the
   controller calls `process` for a non-emergency.
5. The farmer is redirected to the result page.

## 7. Optional private photo

- One JPG or PNG, up to 5 MB, at most 6000 px on each side **and at most 12 megapixels** (`CropListingPhotoService::MAX_KILOBYTES`, `MAX_SIDE`, `MAX_PIXELS`, applied by `StoreAnimalHealthRequest`). Validation reads the real file, not the name.
- `CropListingPhotoService` (shared, unchanged) re-encodes it as JPEG, caps it at 1600 px and strips metadata such as GPS.
  It is saved under a random name in `storage/app/private/animal-health-photos/`, never in `public/`.
- `guidance.animal-health.photo` checks the owner on every request (403/404 otherwise) and sends `private, no-store` and
  `nosniff`. The page never shows the storage path.
- The photo is sent to Gemini **only when AI guidance is requested** (never for an emergency). The page therefore says the
  photo "may be sent" when AI guidance is requested; it never claims it was sent, because an attempt can fail before
  anything leaves the server.
- If the AI says the photo is `unclear` or `not_the_animal`, **none of that answer's clinical content is kept**; the page
  shows a fixed message instead.

## 8. Emergency AI bypass

If any emergency rule applies, the check is saved as `skipped` and **Gemini is never contacted**, so the farmer loses no
time. This is enforced in three places: the controller does not call the service, the service does not process an
emergency, and the database claim (`scopeClaimable`) refuses an emergency record in the same UPDATE. A test proves an
emergency can never be claimed or retried in any status, and that no HTTP request is made.

## 9. Result page

Order: urgency panel first (written by the application) → contagious-disease precautions if they apply → fixed
"preliminary guidance, not a diagnosis" notice → AI guidance (only if `showsAiGuidance()`) or the status/failure
message and retry controls → the "Keep a treatment record" card (secondary) → "What you told us" with the photo.

`showsAiGuidance()` is true only for a completed, non-emergency check whose photo was not unusable. AI text is always
printed with `{{ }}` so HTML in it is shown as text. The AI guidance card says the answer is AI-generated and that we only
check its format, not whether it is medically correct. While the one-time duplicate-emergency warning shows (§13), older
AI guidance, retry controls and the treatment card are hidden.

## 10. Deterministic urgency decision table

Implemented in `AnimalHealthUrgencyService::assess($symptoms, $ageGroup)`. Only ticked signs and age group are used.
A sign that is not ticked means "not reported", never "absent".

| Rule | Condition | Result | Basis |
| --- | --- | --- | --- |
| E1 `breathing_hard` | breathing very hard | emergency | Merck bloat; NGT. Treating it as an emergency for any cause is our conservative decision |
| E2 `cannot_stand` | cannot stand | emergency | NGT: "immediately report… unable to stand" |
| E3 `belly_swollen_suddenly` | belly suddenly swollen | emergency | Merck bloat; NGT. Flagging the swelling alone is ours |
| E4 `young_diarrhoea_severe_weakness` | diarrhoea **and** severely weak **and** age young or not sure | emergency | Merck neonatal diarrhoea. Merck gives no single age for "neonatal", so "not sure" is included on purpose |
| E6 `uncontrolled_bleeding` | heavy bleeding that does not stop | emergency | Government of India NCDC/MoEFCC 2023 §5.1 ("excessive bleeding"), which is about wildlife-attack injuries; applying it to any heavy bleeding is ours |
| E5 `possible_contagious_disease` | mouth blisters/sores or hoof sores | vet needed **plus** infectious-disease precautions (kept even beside an emergency) | WOAH foot-and-mouth disease. It does **not** confirm FMD |
| default `vet_assessment_needed` | anything else, including no sign ticked | vet needed | No source supports a "safe" outcome, so none is ever produced |

Signs with no rule of their own, kept as context for the AI only: dull, lame, drooling, wound, coughing, nasal discharge.

### Veterinary references and their limits

All were read on 2026-12-04. The class comment of `AnimalHealthUrgencyService` quotes the passages used and says what is ours.

| Short name | Source | Used for |
| --- | --- | --- |
| M-BLOAT | [Merck Veterinary Manual: Bloat in Ruminants](https://www.merckvetmanual.com/digestive-system/diseases-of-the-ruminant-forestomach/bloat-in-ruminants) | E1, E3 (sudden swelling, mouth breathing, collapse) |
| NGT | [NGT Veterinary Handbook: Bloat](https://vethandbook.ngt.net.au/Diseases.aspx?diseasenameid=40&id=16) | E1, E2, E3 ("unable to stand" is reported at once) |
| M-DIAR | [Merck Veterinary Manual: Diarrhea in Neonatal Ruminants](https://www.merckvetmanual.com/digestive-system/intestinal-diseases-in-ruminants/diarrhea-in-neonatal-ruminants) | E4 (diarrhoea, dehydration, weakness; no single age for "neonatal") |
| WOAH | [WOAH: Foot-and-mouth disease](https://www.woah.org/en/disease/foot-and-mouth-disease/) | E5 (blisters or sores in the mouth or between the hooves, contagious, must be reported) |
| NCDC | [Government of India, NCDC and MoEFCC, *Guidelines for Addressing Health Emergencies… Arising Out of Human-Wildlife Conflict Situations* (2023), §5.1 (PDF)](https://ncdc.mohfw.gov.in/uploads/pdf/230306_Guidelines_HealthEmergencies%26OneHealth_LowRes%20%281%29.pdf) | E6 ("excessive bleeding" needs immediate treatment) |

**Limits:** the sources are general and mostly not about Bangladesh; the NCDC passage is about injuries after wildlife
attacks, not disease; applying each rule to every animal and every cause is our own conservative decision; the rules were
not reviewed by a veterinarian, and no clinical accuracy is claimed.

## 11. Gemini request and structured response

`AnimalHealthService` builds the instructions and prompt and calls the shared `GeminiClient::generateJson(...)` (Gemini
Interactions API, `store: false`, inline image). **No custom model, CNN or training.** The request contains: species, age
group, ticked signs, duration, eating, drinking, the description and the optional photo. It does **not** contain the
farmer's name, phone, email, account id or the animal name/tag.

The instructions set the language from the **stored** `locale` (also on retries), forbid naming medicines, doses or
procedures, forbid saying the animal is safe, allow making advice only *more* urgent, and tell the model to treat the
farmer's text as data, not as instructions. The urgency is never an input the AI can change.

Required JSON (`additionalProperties: false`):

| Field | Rule |
| --- | --- |
| `photo_assessment` | `no_photo`, `relevant`, `unclear`, `not_the_animal`; must match whether a photo was sent |
| `summary` | text, 10–800 characters |
| `possible_causes` | 0–3 objects `{name (≤120), matching_signs}` |
| `safe_care` | 1–6 texts (≤600 each) |
| `warning_signs` | 1–5 texts |
| `limitations` | 1–5 texts |
| `urgent_vet_advised` | strict boolean |

The answer is **untrusted**. The instructions tell the model not to recommend any medicine, dose, injection or procedure and never to call the animal safe, but those are only instructions. `validateGuidance` checks the shape, types and sizes only. **It cannot check that the advice is medically correct, or that the model obeyed every instruction** (for example, it does not search the text for medicine names), and the page says so. A prompt cannot make prompt injection impossible, only less likely.

## 12. Retry and concurrency protection

- Statuses: `pending → processing → completed | failed`; `skipped` for emergencies. At most **3 attempts** in total,
  with a **30 second** cooldown; an attempt that stays `processing` for 120 s (longer than the 20 s Gemini timeout) counts
  as stuck and may be retried.
- `claimAttempt()` is one `UPDATE … WHERE` that moves the record to `processing`, increments `attempt_count` and returns
  the exact attempt number. If two requests arrive together, only one wins; the other changes nothing and sends nothing.
- `finishAttempt($attempt, …)` writes only if the record is still `processing` **and** `attempt_count` equals that
  number, only the AI-result fields, only to `completed` or `failed`. A late answer from an old attempt cannot overwrite a
  newer one, and the AI can never change the urgency or the farmer's answers.
- No database transaction is held open during the AI call.
- The result page shows the remaining cooldown and a disabled button, refreshes itself when the wait ends, and shows
  "no more tries" when exhausted. The server enforces every limit again on each request (`retryRefusal`).
- Concurrency is tested by **simulating** a second request during the first (one process); it is not tested with two
  simultaneous database connections.

## 13. Duplicate submission handling

The same form sent twice (double click, reload) has the same `submission_token`, so the unique index allows one check; the
second request finds the first and makes **no new AI call**. If the second answers contain an emergency sign but the saved
check does not, the farmer still gets a one-time warning (flashed, bound to that record's id, never saved) with the vet link,
and the original check is left unchanged.

## 14. F18 and F19 integration (neither changed)

- **F18:** every result links to `vets.index?animal=cattle` (cow) or `?animal=goats` (goat), an existing filter. In an
  emergency the "Find a veterinarian" button is the primary action. F17 never books a visit.
- **F19:** `POST …/treatment` redirects to `treatments.create` with only `category=animal`, `subject_name` (the animal name
  or tag, else "Cow"/"Goat") and `problem` (the farmer's original description), using the form's existing old-input
  handling. No AI text is ever copied. Nothing is saved: the farmer writes the treatment and submits the F19 form. The card
  says it is only a record and neither books nor treats.

## 15. English and Bangla

Every farmer-facing string uses `__()` with the English text as the key; the Bangla is in `lang/bn.json`. This covers the
form, the 14 signs and all choices, validation messages, the urgency reasons, statuses, failure, retry and cooldown
messages, photo privacy text, AI headings, the emergency warnings and the treatment card. The AI answer is requested in
the language stored with the check. The Bangla was written with Claude Code and **should be read by a fluent Bangla reader
before the demo**, especially the emergency and precaution text. The farmer's own words and the AI's text are shown as
written, not translated by us.

## 16. Security and privacy summary

Owner-only access; no mass assignment of owner, status or urgency; private photo with metadata stripped; no secrets in logs
or pages; the API key stays in `.env` and is never shown or committed; AI text escaped; provider errors mapped to safe codes;
rate limits on submit and retry.

## 17. Testing strategy

`tests/Feature/AnimalHealth/` (the AI is **always faked** with `Http::fake` and `Http::preventStrayRequests()`; no real
request is made by any test): urgency rule table, validation, submission, duplicate handling, lifecycle and the atomic
claim (with time frozen), access and policy, private photo, result page for every state, retry and cooldown, F18/F19
integration, Bangla rendering (including a check that no F17 page looks up a key missing from `lang/bn.json`). Mutation
checks were done by temporarily removing each safety gate and confirming a test fails. Run: `php artisan test --filter=AnimalHealth`.

## 18. Setup and demonstration

1. `composer setup`, set `GEMINI_API_KEY` (and optionally `GEMINI_MODEL`) in your own `.env`; run `php artisan migrate`; start `composer dev`.
2. Sign in as a Farmer and open the history page directly: `http://127.0.0.1:8000/guidance/animal-health`, then the form: `http://127.0.0.1:8000/guidance/animal-health/create` (the health hub does not link to F17 yet, see §3).
3. Emergency path: tick *Cannot stand up* and submit: the result says contact a vet now, no AI text, no retry button.
4. Normal path: tick *Loose or watery dung*, describe it, submit: urgency panel first, then AI-written guidance.
5. Try again after a failure (stop the network): the cooldown and tries left show. Open the photo URL as another farmer: 404.
6. Use *Start a treatment record* and the vet link. Switch the language to Bangla and repeat.

## 19. Shared-file merge note (F16 PR #47)

F16 and F17 both edit `routes/modules/health.php`, `docs/IA.md`, `docs/ai-usage.md`, `docs/third-party.md` and `lang/bn.json`
in neighbouring lines, so the second PR to merge will probably show text conflicts. Resolution is to **keep both sides**.
Route names do not collide (`guidance.crop-health.*` vs `guidance.animal-health.*`). Keep the JSON valid and without
duplicate keys. The two features do not share code except the unchanged `GeminiClient`.

## 20. Known limitations

- Urgency rules are not clinically validated and only react to ticked signs and age. A farmer who ticks nothing still
  gets "a vet should examine this animal", never "safe".
- AI answers are checked for shape, not accuracy; they can be wrong.
- Prompt-injection protection reduces the risk; it cannot remove it.
- The concurrency tests simulate a second request; they do not use two real connections.
- Live Gemini behaviour was checked only on **four assessments and five requests** (§21). That shows the feature works end
  to end; it does **not** show that the AI's answers are medically correct in general. Structural validation checks the
  shape of an answer, never its accuracy.
- Browser checks were done in **headless Chrome** (Playwright-core). No real phone or other browser was used.
- The Bangla text needs review by a fluent Bangla reader, and the urgency rules, the AI instructions and the fixed
  warnings need review by a veterinary professional. **Neither has happened yet.**
- The Gemini API use needs the same faculty confirmation as F15 (see [third-party.md](../third-party.md)). **Not yet given.**
- SRS ownership and completion status have not been changed here.

## 21. Live verification (4 December 2026, local development)

Done once, by the owner, against the real Gemini API through the real browser form, with a throw-away farmer account on the
local development database. Four assessments, **five real Gemini requests in total** (the budget agreed in advance).
Test names ("Test cow A", ...) and descriptions are synthetic. The timings below are **single observations** from one
machine and one network, not measurements.

| # | Case | What was checked | Result | Browser time |
|---|---|---|---|---|
| A | Cow, English, no photo, loose dung and eating less | Urgency, AI call, saved result | **Passed.** `vet_needed`; one attempt; structured guidance shown with the "AI-generated" label; fixed warnings shown. | 13.4 s |
| B | Goat, **Bangla**, photo, dull and coughing | Stored locale, photo to Gemini, Bangla answer | Submit and the first retry both got **HTTP 503 "high demand" from Gemini** (provider side, temporary). The page showed the safe failure message, the tries-left count and the cooldown. The **final retry succeeded** (attempt 3 of 3, completed, 11.3 s). | submit 10.2 s (failed); final retry 11.3 s |
| C | Cow, English, photo of coloured shapes (not an animal) | Irrelevant-photo handling | **Passed.** The AI judged the photo unusable, so **no AI clinical content is shown**; a notice says so and the urgency panel and fixed advice remain. | 13.6 s |
| D | Cow, "cannot stand up" (emergency) | Emergency bypass | **Passed with zero AI attempts.** Status `skipped`, "Contact a veterinarian now", no retry button. | 2.3 s |

**Request count:** A 1, B 3 (two 503s, then success), C 1, D 0 = **5**. Record #3 reached the three-attempt limit; the
limit was not bypassed.

**Final observed answer for record #3 (Bangla goat):** written in Bangla because the locale stored with the check is `bn`;
it used the stored private photo (assessment "relevant", shown as supporting information only); possible causes
(pneumonia or another respiratory infection, a common cold) were shown as unconfirmed possibilities; safe care was only
shade, clean water and separating the animal; warning signs and limitations were present; the AI also asked for a vet
sooner. In the two answers shown (cases A and B; case C's content was suppressed), I saw **no medicine or dose, no invasive procedure, no confirmed diagnosis
and no "your animal is safe"**. That is a reading of two answers, not a guarantee about future answers.

**Browser checks (headless Chrome, 1280 px and 390 px, light and dark, English and Bangla):** form, history, completed,
failed-with-retry, emergency and unusable-photo results, and the private photo all rendered; no console errors, no broken
images and no horizontal overflow on any F17 page (measured outside the shared header). The private photo URL returns 404
to another farmer (tested in the automated tests).

**F18:** the result links to `/vets?animal=cattle` for a cow and `/vets?animal=goats` for a goat, and those pages load.
**F19:** *Start a treatment record* opened `/treatments/create` with the animal name and the farmer's description filled in;
no treatment record was created.

**Direct demonstration URLs** (sign in as a Farmer; the health hub does not link to F17 yet): `/guidance/animal-health`,
`/guidance/animal-health/create`, and a result `/guidance/animal-health/{id}`.

**Problems found outside F17 (not changed here):**
- The shared site header is about **37 px wider than the viewport on desktop** for signed-in users, on every page.
- On a local database that has not run teammates' migrations, the **dashboard returns HTTP 500** (missing `price_offers`
  table). Six unrelated teammate migrations were still pending; only the F17 migration was applied.

**Data safety:** before the F17 migration the database and the private storage folder were backed up, and the F16 tables
and photos were confirmed unchanged afterwards. A second dump taken after the migration (`--single-transaction
--no-tablespaces`) completed with exit code 0. No restore test was done.

**Photo attribution.** The goat photo used for case B: *Multicoloured Goat.jpg*, author Seimawu Sugri Seidu, licence
CC BY-SA 4.0, source <https://commons.wikimedia.org/wiki/File:Multicoloured_Goat.jpg>. It was used only for local testing
and is not part of the repository.
