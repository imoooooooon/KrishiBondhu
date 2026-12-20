# F22: Job Complaint Handling

Owner: Mehrab Hossain Nizami (`mugdhoo44`) · Sprint 3 · Issue #67 · Branch `mehrab/f22-job-complaints`
Builds on F20 (farm jobs, #10) and F21 (applications and bookings, #60). Written with Claude Code (see `docs/ai-usage.md`).

> **SRS R22 / F22:** "Farmers and workers can submit complaints linked to a job or booking. Administrators can review
> complaints, record their response, and update the complaint status. Users can view the response."

## 1. What a successful demonstration looks like

A booked worker opens their booking, chooses **Report a problem** and sends a complaint, then sees it as
**Submitted**. Nobody else can open it, including the farmer, the group leader and unrelated users. An
administrator moves it to **Under review**, then resolves it with a written explanation. The worker sees both steps
and the answer in the history. The farmer can report a problem with their own job too. If a second administrator's
form was opened before that update, it is refused and the first answer is kept.

## 2. Decisions

| Question | Decision | Decided by |
| --- | --- | --- |
| Can a worker who applied but was never booked complain? | Yes, about the **job** (not about a booking). Applying, or being on an application's roster, in any status (negotiating, agreed, rejected, withdrawn or confirmed), is the proof of taking part. | Mehrab, 2026-12-05 |
| How does an administrator exist? | Only through the `admin` role, which sign-up never offers. A demo administrator (01700000014) is in the local demo data only. For a real account the team runs the command in §12. | Mehrab, 2026-12-05 |
| Who can read a complaint? | Its author, and administrators who are not involved. Owning the job or leading the group gives no access. | Brief default |
| Conflict of interest | An administrator who wrote the complaint, or who took part in its job (as its farmer, an applicant, a group leader or a worker on any roster), can neither open nor answer it. It is also left out of their list. Another administrator handles it. | Brief default (conservative) |
| Statuses | `submitted` → `under_review` → `resolved`, or `submitted` → `resolved` directly. While under review, an administrator can add more responses. `resolved` is final. There is no rejected, withdrawn or reopened state. | Brief |
| What "resolved" means | An administrator finished handling the report and explained the outcome, which may be that the complaint was not upheld. It changes nothing else: no booking, wage, order or balance. | Brief |
| Duplicates | A server-made `submission_token` per form, so a double click makes one complaint. There is no "one complaint per booking" rule, because a separate incident deserves a separate complaint. | Brief, existing convention |
| Attachments, editing, withdrawal | Not built. | Brief |

## 3. Scope

**In scope:**
- Submitting a complaint from a job, application or booking page.
- "My complaints", with a list and a detail page.
- The administrator list with a status filter, and the detail and response page.
- Append-only history.
- Private in-app notifications for eligible administrators and authors (#136).
- Stale-form protection.
- The conflict-of-interest rule.
- Bangla text.
- Demo data.

**Out of scope:**
- Attachments.
- E-mail, SMS and push notifications.
- Chat.
- Penalties, refunds and account suspension.
- Ratings and attendance.
- Editing or withdrawing a complaint.
- Internal (hidden) administrator notes.
- The rest of the administration area (`admin.dashboard`, users, listings, markets and activity stay planned).
- F23 voice.

## 4. Data model

```mermaid
erDiagram
    users ||--o{ complaints : "writes (complainant_id)"
    farm_jobs ||--o{ complaints : "is about (farm_job_id)"
    bookings ||--o{ complaints : "is about, optional (booking_id)"
    complaints ||--o{ complaint_updates : "history"
    users ||--o{ complaint_updates : "acts (actor_id)"
```

`complaints` columns:

| Column | Meaning |
| --- | --- |
| `complainant_id` | Who wrote it. Always taken from the login. |
| `complainant_role` | `farmer` or `worker`: how they took part in the job. Set by the server: `farmer` when they own the job. |
| `farm_job_id`, `booking_id` | The job, and for a booking complaint the booking. The job is always the booking's own job. |
| `subject`, `description` | Up to 150 and 5,000 characters. |
| `status` | `submitted`, `under_review` or `resolved`. |
| `version` | Starts at 1 and goes up by 1 with each administrator update. Used for the stale-form check. |
| `submission_token` | Unique per complainant. Makes a double submission harmless. |
| `resolved_at`, timestamps | When it was resolved, created and last updated. |

**Indexes on `complaints`:**
- `(complainant_id, created_at)` for "My complaints".
- `(status, created_at)` for the administrators' list and filter.
- The foreign keys on job and booking.
- `unique(complainant_id, submission_token)`.

**`complaint_updates`** is append-only. Each row holds `complaint_id`, `actor_id`, `from_status` (null for the
submission), `to_status`, `response` (nullable) and `created_at`, with no `updated_at`. Each row is one event: the
submission, a status change, a response, or a status change with a response. There is no route that edits or deletes
a history row.

**Deletion behaviour:**
- Jobs, applications and bookings are never deleted. F20 closes jobs instead, and F21 ends applications.
- There is no account deletion.
- Every F22 foreign key is `RESTRICT`, so the database itself refuses to delete a booking, job, user or complaint that
  a complaint or history row points to. This is tested.

**What a complainant sees when the job is closed or past:**
- A worker can no longer open a closed or past job's page (F20 rule).
- Their complaint still shows the job title, without a broken link. The booking link stays, because booking parties
  can always open their booking.

## 5. Eligibility (who can complain about what)

| Complaint about | Allowed | Checked by |
| --- | --- | --- |
| A job | The job's farmer, or anyone who is the applicant (or group leader) of any application for the job, or on any application's copied roster, in any application status | `ComplaintPolicy::create` → `FarmJob::involves` (scope `involving`) |
| A booking | The booking's farmer, its applicant or group leader, or a worker on its roster (`Booking::involves`, the same rule as `BookingPolicy::view`) | `ComplaintPolicy::create` → `Booking::involves` |

Everyone else gets "404 Not Found" on both the form (`complaints.create`) and the submission (`complaints.store`).
That includes other farmers, other workers, group members who were not on that roster, and administrators who are
not involved. A role alone is never enough: being a "worker" does not let someone complain about a job they never
applied for.

**How the job and booking are chosen:**
- The form sends `booking_id` (for a booking) or `job_id` (for a job).
- For a booking, the job is the booking's own job. A `job_id` sent next to a `booking_id` must be that same job,
  otherwise the request gets 404. This was tested even for a farmer who owns both jobs.
- A booking number that does not exist never quietly becomes a job complaint.

## 6. Group participation

**Eligibility comes from the F21 roster copy**, `job_application_workers`, not from the group's current members:
- A worker who was on a booking's roster can still complain after leaving the group (tested).
- A group member who was not on that application's roster cannot complain about the job or the booking (tested).

**The group leader:**
- The leader is the applicant, so they can complain about the booking in their own name.
- They cannot read any member's complaint. Each person's complaint is their own.

**Group members without accounts:** F21 has none. A leader can only put workers on a roster after they accept an
invitation sent to their worker account, so everyone who worked has an account and can complain for themselves. A
leader who complains on behalf of the group writes that in their own complaint.

## 7. Status transitions

| From | Administrator chooses | Response | Result |
| --- | --- | --- | --- |
| `submitted` | `under_review` | optional | Under review |
| `submitted` | `resolved` | **required** | Resolved |
| `under_review` | `under_review` | **required** (otherwise nothing would change) | Another response is added |
| `under_review` | `resolved` | **required** | Resolved |
| `resolved` | anything | — | Refused: "already resolved, its history is final" |
| any | `submitted`, or an unknown value | — | Refused |

`Complaint::TRANSITIONS` holds this table, and `ComplaintService::respond` enforces it on the locked row. The form
only offers the allowed choices. The complainant has no form that can change a status or a response.

## 8. Privacy and visibility

| Who | "My complaints" | One complaint (`complaints.show`) | Admin list | Admin page and update |
| --- | --- | --- | --- | --- |
| The complainant | Their own only | Yes | 403 (unless also an administrator) | 404 (unless also an uninvolved administrator) |
| The job's farmer, the group leader, other workers on the roster | Only their own | 404 | 403 | 404 |
| Unrelated users | Only their own | 404 | 403 | 404 |
| An uninvolved administrator | Their own | 404 (they use the admin pages) | Yes | Yes |
| An involved administrator | Their own | Their own only | Complaints about their job are left out | 403 "another administrator must handle it" |

Other rules that keep complaints private:
- **No public pages:** complaints never appear on job, application or booking pages for other people (tested).
- **Private alerts (#136)** go to eligible administrators once on submission. The author receives status changes
  and further responses. The reported person receives nothing. The preview contains the complaint reference and
  event only. The inbox rechecks administrator eligibility, including later job participation, for the list, badge
  and read actions. See `ComplaintNotificationTest`.
- **No JSON:** there are no JSON endpoints, and `submission_token` is hidden on the model.
- **The administrator page shows only what handling needs:**
  - the complainant's name, mobile number and role;
  - the job's title, farmer, location, date and status;
  - for a booking, the reference, applicant or leader, group name, headcount and agreed wage.
- **What the complainant sees of administrators:** "Administrator", not the administrator's name. Administrators see
  each other's names.
- **Escaping:** every text is printed with Blade `{{ }}`, so typed HTML is shown as text (tested with `<script>`).
- **CSRF:** every form uses Laravel's CSRF token.

## 9. Administrator response, duplicates and stale updates

**The update itself:**
- Each update saves the history row and the complaint's new status, version and `resolved_at` in **one transaction**
  (`ComplaintService::respond`). Either all of it is saved or none of it.
- The response is shown to the complainant, and the form says so.

**Stale forms:**
- The admin form sends the complaint's `version` as it was when the page opened.
- The service first **locks the complaint row** (`SELECT … FOR UPDATE`), then compares versions.
- If another administrator saved in between, the version is higher. The update is refused with: "This complaint
  changed after you opened it. Nothing was saved. Read the latest update below, then answer again." The first
  administrator's response and history stay exactly as saved, and the second administrator's typed text is kept in
  the form.

**Why both are needed:**
- The transaction alone would not stop a stale form: it only makes each save all-or-nothing.
- The version check alone, without the lock, could pass for two requests at the same moment. Both would read version
  1 before either commits.
- The lock makes the second request wait and then read version 2. §10 shows this was tested by removing the lock.

**Duplicates:**
- The form carries a `submission_token` made by the server.
- Sending the same form again returns the complaint already saved, with "This complaint was already sent. It was
  not sent twice."
- If two copies arrive at the same moment, the unique key `(complainant_id, submission_token)` lets only one in, and
  the service returns that one.
- Sending a complaint is also limited to 10 per minute per account (`throttle:10,1,complaint-create`). That limits
  abuse; it is not what stops duplicates.

## 10. Evidence (what actually ran, 2026-12-05, MySQL 8.4 test database `krishibondhu_test`)

```bash
php artisan test tests/Feature/Complaints   # 24 tests: all passed
composer check                               # Pint, boot, MySQL connectivity, full suite: 1191 tests passed
```

| File | Tests | What they prove |
| --- | --- | --- |
| `ComplaintSubmissionTest` | 10 | **Eligibility:** a worker's booking complaint, the farmer's job and booking complaints, a rejected applicant (job yes, booking no), group roster rules (even after leaving the group), and 404 for strangers, other farmers, uninvolved administrators and unknown bookings. **Tampering:** a booking paired with another job is refused. **Validation:** limits of 150 and 5,000 characters. **Ignored fields:** complainant, status, version and response sent in the form. **Duplicates:** the same token makes one complaint; a new form makes another. |
| `ComplaintPrivacyTest` | 5 | **Listing:** only one's own complaints are listed. **Hidden from others:** the job owner, group leader and strangers get 404 or 403 everywhere. **Administrators:** they review, but an administrator who is the job's farmer does not see or open the complaint. **Escaping:** `<script>` is escaped on all four pages. **Deletion:** the database refuses to delete the booking, job, user or complaint. **Closed jobs:** no broken link. |
| `AdminComplaintReviewTest` | 8 | **Full path:** submitted → under review → response → resolved, with actor, from/to status, response and timestamp for each step, and the worker seeing all of it in order. **Resolving:** direct resolution works, and resolving needs a response. **Refused:** invalid and post-resolution transitions, non-administrators (404) and involved administrators (403). **Stale forms:** refused, with the newer response kept. **List:** the filter and the dashboard count. |
| `ComplaintConcurrencyTest` | 1 | **Race:** a second PHP process (`tests/Feature/WorkerBooking/hold_lock.php`) locks the complaint, writes an answer and version 2, and commits after 1.5 s. The app's update from a version-1 form waits for it, then is refused. |

**Mutation check:** I removed `lockForUpdate()` from `ComplaintService::respond` on purpose. The race test then
**failed**: the stale update went through and overwrote the status. With the lock restored, it passed.

**Also checked (temporary tests, deleted after running):**
- All 14 F22-related pages rendered without errors in English and Bangla, as farmer, worker and administrator.
- `ComplaintDemoSeeder` works and adds nothing when run twice.

**Not yet done:** a visual check in a browser (light and dark theme, phone width).

## 11. Pages and routes

| Route | Page | Who |
| --- | --- | --- |
| `complaints.index` `GET /complaints` | My complaints (paginated, empty state) | Signed in; own complaints only |
| `complaints.create` `GET /complaints/create?job=` or `?booking=` | Form with the job or booking, and what sending does | Eligible people (§5) |
| `complaints.store` `POST /complaints` | Saves; redirects to the complaint | Eligible people; 10 per minute |
| `complaints.show` `GET /complaints/{complaint}` | The complaint, its status and answers, and what the statuses mean | The complainant |
| `admin.complaints.index` `GET /admin/complaints?status=` | Tabs: needs action (default), submitted, under review, resolved, all; 15 per page | Administrators (involved complaints left out) |
| `admin.complaints.show` `GET /admin/complaints/{complaint}` | Complainant, job or booking context, report, history, response form | Uninvolved administrators |
| `admin.complaints.update` `PATCH /admin/complaints/{complaint}` | Saves a response and/or status | Uninvolved administrators |

**Entry points:**
- **Report a problem** on:
  - the job page (the farmer's owner card);
  - each application page (a booking complaint once confirmed, otherwise a job complaint);
  - each booking page.
- **My complaints** on the jobs page.
- A **Job complaints** card on the dashboard, shown only to administrators, with the number that need action.

## 12. Setup and manual demonstration

```bash
php artisan migrate                                  # creates complaints and complaint_updates (nothing else changes)
php artisan db:seed --class=FarmJobDemoSeeder        # if the demo jobs are not there yet
php artisan db:seed --class=ComplaintDemoSeeder      # demo administrator + a booking for Rafiq (local only)
composer dev
```

To give a real account the administrator role (team decision, never from the app):

```bash
php artisan tinker --execute="App\Models\User::where('phone','01XXXXXXXXX')->firstOrFail()->roles()->syncWithoutDetaching(App\Models\Role::where('slug','admin')->value('id'));"
```

**Demo accounts:** the password is always `password`.
- Rafiq, worker: `01700000003`.
- Karim, farmer: `01700000001`.
- Salma, farmer and worker: `01700000002`.
- Administrator: `01700000014`.

1. **The worker reports a booking problem.** Sign in as **Rafiq**, open **My bookings**, open the booking, choose
   **Report a problem**, write a subject and description, and send. The page shows **Submitted** and "Complaint sent".
2. **Nobody else can see it.** Sign in as **Salma** and open the complaint's address (`/complaints/<id>`): it is
   "404 Not Found". Karim, the job's farmer, gets 404 too.
3. **The administrator reviews.** Sign in as the **administrator**. On the dashboard, open **Review complaints** and
   then the complaint. Choose **Under review: you are looking into it**, then **Save update**.
4. **The administrator resolves.** Choose **Resolved**, write the explanation (for example "The farmer paid the
   remaining wage on …"), then **Save update**. Saving without a response shows an error and saves nothing.
5. **The worker sees the answer.** Sign in as **Rafiq**. The complaint shows **Resolved** and the history: Complaint
   sent → Submitted → Under review → Resolved, with the response.
6. **The farmer reports a job problem.** Sign in as **Karim**, open the job from **My posted jobs**, choose
   **Report a problem** in "Applications and bookings", and send.
7. **A stale form is refused.**
   1. As the administrator, open Karim's complaint in **two tabs**.
   2. In tab 1, mark it under review.
   3. In tab 2, which still shows the old version, write a response and save.
   4. Tab 2 says "This complaint changed after you opened it. Nothing was saved." It shows tab 1's update and keeps
      the typed text. Save again to add it.
8. **The conflict of interest works.** Give Karim the administrator role with the tinker command above. As Karim,
   `/admin/complaints` does not list complaints about his jobs, and opening one is refused.

## 13. Requirements traceability

| SRS R22 phrase | Where |
| --- | --- |
| "Farmers and workers can submit complaints" | `ComplaintPolicy::create`, `StoreComplaintRequest`, `ComplaintService::submit`, `complaints/create` |
| "linked to a job or booking" | `complaints.farm_job_id`, `complaints.booking_id`, `StoreComplaintRequest::resolveContext` |
| "Administrators can review complaints" | `Admin\ComplaintController@index/show`, `ComplaintPolicy::review/handle` |
| "record their response, and update the complaint status" | `ComplaintService::respond`, `complaint_updates`, `RespondToComplaintRequest` |
| "Users can view the response" | `complaints.show`, `complaints/_history` |

## 14. Known limitations and open questions

- **One administrator cannot handle complaints about their own jobs.** If the only administrator is involved, the
  complaint waits until the team gives another account the role.
- **No automatic reassignment.** A newly eligible administrator can check the complaint list. Submission alerts are sent once.
- **A resolved complaint cannot be reopened.** A new problem needs a new complaint.
- **The rest of the administration area is not built.** There is no `admin.dashboard`, and no role management in the
  app.
- **The Bangla wording needs a team check.**
- **No browser check yet:** light and dark theme, and phone width.
- **Changes to F20/F21 files, all small:**
  - the participation helpers `FarmJob::involving/involves` and `Booking::involves`;
  - `BookingPolicy::view` now calls `Booking::involves`, with the same rule;
  - "Report a problem" links on the job, application and booking pages;
  - "My complaints" on the jobs page.
- **Shared files touched:** `lang/bn.json`, the dashboard, `DemoSeeder` and `docs/demo-assets.md`.
- **The demo administrator is demo data:** it must be removed with the other demo accounts before release.
