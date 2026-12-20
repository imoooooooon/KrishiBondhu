# F21: Worker Booking and Wage Negotiation

Owner: Mehrab Hossain Nizami (`mehrab/`, GitHub `mugdhoo44`) · Sprint 2 · Issue #60 · Builds on F20 (farm jobs, issue #10).

> **SRS R21 / F21:** "Workers can apply individually or through a group leader. Farmers and workers can agree on
> daily, task-based, or unit-based wages. Farmers confirm bookings, and the system prevents bookings beyond the
> required worker count."

## 1. What a successful demonstration looks like

A worker applies for a farm job alone and proposes a wage; the farmer counters; the worker accepts; the farmer
confirms the booking. A group leader applies for some members of their group (each member joined by accepting an
invitation); the two sides negotiate a task wage for the whole group; the farmer confirms the group. A further group
that is bigger than the places left is refused and nothing is booked. Another account cannot read or change any of it.

## 2. Decisions

Decided with Mehrab on 2026-12-05 before building:

| Question | Decision |
| --- | --- |
| How does a worker join a group? | **Invite + accept.** The leader invites a registered worker by mobile number; the worker must accept before they can be put on any roster. Members can leave; the leader can remove them. |
| Cancelling a confirmed booking? | First out of scope. **Changed on 2026-12-20 (issue #119): possible until the day before the work** (§9.3). |
| Same worker booked on two jobs on the same date? | First not enforced. **Changed on 2026-12-19: refused** (§9.1). |

Other decisions made while building (all reversible):

- **Agreement and confirmation are separate.** Accepting an offer only fixes the wage (`agreed`). It reserves no
  place. Places are taken only when the farmer confirms.
- **The leader is not a member row.** When applying, the leader ticks "I will work too" or only represents the group.
- **One live application per person per job.** A worker cannot be in their own application and in a group's at the
  same time. After one ends (rejected or withdrawn), they may apply again.
- **A farmer cannot apply for their own job** (an account can be both farmer and worker).
- **No partial group bookings.** A group is confirmed whole or not at all.
- **Ending an application:** the farmer *rejects*, the applicant *withdraws*, at any time before confirmation.
  There is no separate "reject this offer but keep talking" action: the other side either accepts, counters or ends.
- **A job edit cannot undo bookings:** after a booking, "workers needed" cannot go below the booked headcount, and
  the work date cannot move (the workers agreed to that date). The advertised wage can still change: bookings keep
  their own copy of the agreed terms.
- **A closed or past job** blocks new applications, offers and confirmations. Withdrawing, rejecting and reading stay
  possible, and confirmed bookings stay.

## 3. Scope boundaries

Not part of F21: payroll or payment (F26 covers orders only), attendance of single workers, penalties, refunds,
external messaging and complaints (F22, see §15).

### In-app job activity (#136)

The farmer receives each new application. Counteroffers, acceptance, withdrawal and rejection notify the other
negotiating party. Booking confirmation, cancellation and confirmed completion include the booked roster.
A completion report goes to the person who can confirm it. The action's author never receives their own alert.

The signed-in bell shows the unread count and five recent alerts. **View all notifications** shows ten per
page above the existing private follow-up reminders. Opening an alert marks it read and takes the user to the
current application or booking. Marking one or all alerts read does not answer an offer or complete a reminder.
Your turn still shows only actionable items. Alerts refresh on page load.

Laravel's database channel writes to `notifications` in the same transaction as each change. There is no external
service, background worker or backfill. See `JobActivityTest` for recipient and privacy checks.

## 4. Data model

Migration `database/migrations/2026_12_07_100000_create_worker_booking_tables.php` (only creates tables; nothing in
F20's `farm_jobs` table changes).

```mermaid
erDiagram
    users ||--o{ farm_jobs : "posts (F20)"
    users ||--o{ worker_groups : leads
    worker_groups ||--o{ worker_group_members : has
    users ||--o{ worker_group_members : "is invited / member"
    farm_jobs ||--o{ job_applications : receives
    users ||--o{ job_applications : "applies (worker or leader)"
    worker_groups |o--o{ job_applications : "applied for"
    job_applications ||--|{ job_application_workers : "roster copy"
    job_applications ||--|{ wage_offers : "negotiation history"
    job_applications ||--o| bookings : "confirmed as"
    wage_offers ||--o| bookings : "accepted terms"
```

| Table | Key columns | Invariant enforced by the database |
| --- | --- | --- |
| `worker_groups` | `leader_id`, `name` | unique (`leader_id`, `name`) |
| `worker_group_members` | `worker_group_id`, `worker_id`, `status` invited/active, `joined_at` | unique (`worker_group_id`, `worker_id`) |
| `job_applications` | `farm_job_id`, `applicant_id`, `worker_group_id`, `group_name` (copy), `headcount`, `note`, `status`, `active_slot`, `ended_by_id`, `ended_at` | unique (`farm_job_id`, `applicant_id`, `active_slot`): one live application per applicant and job |
| `job_application_workers` | `job_application_id`, `farm_job_id` (copy), `worker_id`, `active_slot` | unique (`job_application_id`, `worker_id`): nobody twice on a roster; unique (`farm_job_id`, `worker_id`, `active_slot`): nobody in two live applications for one job |
| `wage_offers` | `side` farmer/worker, `proposed_by_id`, `amount` decimal(10,2), `wage_basis`, `unit_label`, `task_scope`, `status`, `pending_slot`, `responded_by_id`, `responded_at` | unique (`job_application_id`, `pending_slot`): at most one pending offer |
| `bookings` | `job_application_id`, `farm_job_id`, `farmer_id`, `applicant_id`, `wage_offer_id`, copies of `headcount`, `wage_amount`, `wage_basis`, `unit_label`, `task_scope`, `work_date`, `status`, `confirmed_at` | unique (`job_application_id`): one booking per application |

Migration `2026_12_20_300000_add_cancellation_and_completion_to_bookings.php` (issue #119) only adds empty columns to
`bookings`: `cancelled_by_id`, `cancelled_at`, `cancel_reason`, `completion_reported_by_id`, `completion_reported_at`,
`units_completed`, `completed_by_id`, `completed_at`, `final_wage`. Offer expiry and wage guidance store nothing new.

**The "slot" trick.** `active_slot` and `pending_slot` are `1` while a row is live and `NULL` once it ends. MySQL allows
many `NULL`s in a unique index, so "unique (…, slot)" means *at most one live row*, while ended rows stay as history.
This is the same technique F3 uses (`price_offers.open_slot`).

**Deletion behaviour.** Jobs and users are never deleted while they have history (`restrictOnDelete`), as in F20.
Deleting a group deletes its memberships (`cascadeOnDelete`); applications and bookings keep `group_name` and their
roster copy, and their `worker_group_id` becomes `NULL` (`nullOnDelete`). Applications, offers and bookings are never
deleted by the application.

## 5. States and transitions

Application (`job_applications.status`), enforced in `App\Services\WorkerBookingService`:

| From | Action | Who | To |
| --- | --- | --- | --- |
| (none) | apply (first offer, side "worker") | worker, or group leader | `negotiating` |
| `negotiating` | accept the pending offer | the side that did **not** make it | `agreed` |
| `negotiating` | counter (new pending offer) | the side that did **not** make the pending one | `negotiating` |
| `negotiating`, `agreed` | reject | the job's farmer | `rejected` (final) |
| `negotiating`, `agreed` | withdraw | the applicant or group leader | `withdrawn` (final) |
| `agreed` | confirm, if the whole roster fits | the job's farmer | `confirmed` (creates the booking) |
| `confirmed` | cancel the booking, before the work date | the job's farmer, or the applicant or leader | `cancelled` (final) |

Offers (`wage_offers.status`): `pending` → `accepted` (answered with accept), `superseded` (answered with a
counteroffer), `expired` (not answered in 48 hours, then replaced by a new offer), `rejected` (the other side ended the application while it was pending) or `withdrawn` (its own author
ended the application while it was pending). An offer row is never edited into a different offer: a counteroffer is
a new row, so the history is complete. Every answer form sends the id of the pending offer it answers; if that offer
is no longer pending, nothing changes and the person sees "This offer was already answered or replaced".

Workers on a group's roster (other than the leader) can read the application but never act on it.

## 6. Authorization

Every rule is checked on the server; buttons are only hidden for convenience.

| Action | Rule | Where |
| --- | --- | --- |
| Apply | agricultural worker role; not the job's farmer | `JobApplicationPolicy::create`, `ApplyForJobRequest` |
| Apply for a group | the group must be the signed-in user's own (`exists … where leader_id = me`); roster = active members only | `ApplyForJobRequest`, `WorkerBookingService::groupRoster` |
| Read an application | the job's farmer, the applicant, or a worker on its roster; others 404 | `JobApplicationPolicy::view` |
| Accept / counter / withdraw | the applicant or leader (worker route) | `JobApplicationPolicy::respondAsWorker` + service |
| Accept / counter / reject | the job's farmer (farmer route) | `JobApplicationPolicy::respondAsFarmer` + service |
| Applications list, confirm | the job's farmer | `FarmJobPolicy::manageBookings` + service |
| Read a booking | the farmer, the applicant, or a booked worker; others 404 | `BookingPolicy::view` |
| Cancel a booking, report or confirm finished work | the farmer or the applicant; other booked workers 403, others 404 | `BookingPolicy::manage` + `BookingLifecycleService` |
| Group: rename, invite, delete | the leader (members 403, strangers 404) | `WorkerGroupPolicy` |
| Group: remove a member | the leader, or the member themself | `WorkerGroupPolicy::removeMember` |
| Group: accept an invitation | only one's own invitation (looked up from the login) | `WorkerGroupController::accept` |

Identities come from the login, never from the form: `farmer_id`, `applicant_id`, `leader_id`, `proposed_by_id` and
`headcount` are set by the server. `{application}` under `{job}` and `{membership}` under `{group}` use scoped route
bindings, so a tampered id from another job or group is "404 Not Found". All forms use CSRF tokens and Blade escaping.
Applying is limited to 10 per minute per account, and inviting to 10 per minute: an invitation's error says whether a
mobile number belongs to a worker account, so it must not be usable to scan numbers.

## 7. Wage meaning

Money is `decimal(10,2)` taka, more than 0 and at most 99,999,999.99 (same limits as F20). Totals are calculated with
`Brick\Math\BigDecimal`, never floats.

| Basis | Meaning | Estimate shown |
| --- | --- | --- |
| `daily` | taka per worker per day. A F20 job has one work date, so the work is one day. | amount × workers × 1 day, labelled "estimate" |
| `task` + `per_worker` | each worker gets this amount for the task described in the job | amount × workers, labelled "estimate" |
| `task` + `whole_group` | this amount is for the whole group (group applications only) | the amount itself |
| `unit` | taka per worker per named unit (bag, maund …), as in F20 | **none**: the number of units is unknown until the work is done |

A single worker's task wage is always `per_worker`. After the work the final wage is stored (§9.4); paying it is not part
of F21.

## 8. Group representation

- A group has one leader (an agricultural worker). Membership needs the worker's acceptance.
- The leader picks the roster per application from the **active** members and says whether they also work.
- The roster is copied into `job_application_workers` when applying. Leaving, removal, renaming or deleting the group
  later never changes an application already sent or a booking.
- Only the leader negotiates for the group. Roster members can read the application and the booking.

## 9. Capacity and concurrency

`remaining places = farm_jobs.required_workers − SUM(bookings.headcount)` for confirmed bookings, counted in
**workers**, not booking rows.

Confirming (`WorkerBookingService::confirm`), in one database transaction:

1. `SELECT … FOR UPDATE` on the **job row**. Every F21 write and the F20 job edit take this lock first, so for one
   job they happen one after another. Lock order everywhere: job → application → offers / bookings (no deadlocks).
2. Re-read the application on that job (locked), its accepted offer and its roster count.
3. Refuse if it is already confirmed, not yet agreed, or the job is closed or past.
4. Read the booked headcount with a **locking read** (`SUM … FOR UPDATE`), which always sees the latest commit.
5. Refuse if the whole roster does not fit; otherwise insert the booking (agreed terms copied) and mark the
   application `confirmed`. Any error rolls everything back.

The unique key on `bookings.job_application_id` is the last guard against a double confirmation; the service turns
that error into "already confirmed". The F20 edit (`FarmJobController::update`) takes the same job lock and refuses to
go below the booked headcount.

### 9.1 One booking per worker per day (added 2026-12-19)

A job has one work date and no hours, so a confirmed booking takes the worker's whole day. `confirm()` refuses the
booking if anyone on the roster has a confirmed booking on that date, and names them (a group is never partly booked).
`apply()` makes the same check early. Applying to several jobs on one date stays allowed until one is confirmed, and a
leader who only represents the group is not counted as working.

Two farmers confirming the same worker lock two different job rows, so the job lock cannot stop them. `confirm()`
therefore also locks the user rows of the roster, the applicant and the farmer, in id order. Full lock order:
job → application → roster → users → offers / bookings. No plain `SELECT` may run before the users are locked: in MySQL
the first one fixes the snapshot, and the check could miss a booking committed during the wait.

Bookings made before this rule are not changed.

### 9.2 "Your turn" (added 2026-12-19)

`JobApplication::waitingForWorker` (a farmer's counteroffer) and `waitingForFarmer` (a worker's offer to answer, or an
agreed wage to confirm) count applications on open jobs only. They feed the dashboard card, the number on each card in
My posted jobs, and the `?filter=your-turn` tab in My posted jobs and My applications. Nothing is stored or sent.

### 9.3 Cancelling a booking (added 2026-12-20)

The farmer, or the applicant or group leader, cancels the whole booking with a reason, until the day before the work date
(Bangladesh date). On the day itself the work may have begun, so a problem then is a complaint (F22). The booking becomes
`cancelled`, so its places are free again: capacity and §9.1 count only `confirmed` bookings. The application becomes
`cancelled` and its `active_slot` becomes `NULL`, so the same workers may apply for this job again.

### 9.4 Finished work and final wage (added 2026-12-20)

From the work date on, one side reports the work finished and the **other** side confirms. A unit wage needs the units all
workers finished together: final wage = units × agreed amount. Other wages use the estimate of §7. Until it is confirmed,
either side may send another number, which the opposite side must then confirm. The confirmation carries the number the
person saw, so a number that changed meanwhile is refused. The final wage is stored, not paid.

A completed booking keeps status `confirmed` and gets `completed_at`. A separate status would have freed its places while
the job is still open on the work date.

Both actions (`BookingLifecycleService`) lock job → application → booking, like every other F21 write.

### 9.5 Offer expiry (added 2026-12-20)

An offer can be accepted for 48 hours (`WageOffer::VALID_HOURS`). Expiry is worked out from `created_at`, so no scheduled
job is needed. After that nobody can accept it and the turn goes back to its author, who may send a new offer; the other
side may still counter. Offers that were already older than 48 hours when this was released are expired at once.

### 9.6 Wage guidance (added 2026-12-20)

`WageGuidanceService` shows the usual agreed wage on the job page and above the counteroffer form. It compares confirmed
bookings of the last 90 days with the same work type, wage basis and unit. Task wages and "other" work are never compared.
To keep one person's wage private it needs 5 bookings from at least 3 farmers and 3 applicants, leaves out the lowest and
highest quarter, and rounds outwards to 10 taka.

## 10. Evidence (what actually ran, 2026-12-05, MySQL 8.4 test database `krishibondhu_test`)

`tests/Feature/WorkerBooking/`: 42 tests. Full suite `php artisan test`: **971 passed** (929 before F21). `pint`: passed.

| File | Covers |
| --- | --- |
| `JobApplicationTest` (11) | individual and group applications, roster copy, leader-only representation, invalid membership, wage validation, duplicates, closed/past/own/full jobs, roles, pages |
| `WageNegotiationTest` (8) | history kept, basis changes, own offer, superseded offer from an old page, after agreement, reject/withdraw, closed job, strangers and roster members (404) |
| `BookingConfirmationTest` (12) | confirm, before agreement, owner only, capacity in workers, oversized group with no partial records, double confirm, final after confirm, closed job, terms unchanged after a job edit, F20 edit limits, F20 edit without bookings |
| `WorkerGroupTest` (7) | create, roles, invite + accept, invalid invitations, leader-only actions, foreign membership id, leave and delete keeping applications |
| `BookingConcurrencyTest` (4) | real races, below |

**Race tests.** `BookingConcurrencyTest` starts a second PHP process (`hold_lock.php`) that takes the job-row lock,
books workers or counters, waits 1.5 s and commits. During that time the test's own request runs and must wait
(asserted: more than 1 s), then continue on the committed data. The covered races: two confirmations for the last
places (no overbooking), the same application from two tabs (one booking), accept vs counteroffer (stale accept
refused), and a job edit vs a confirmation (cannot cut below the booking).

**Mutation check** (the locks removed on purpose, then restored):

| Change | Result |
| --- | --- |
| all `lockForUpdate()` removed from `WorkerBookingService` | overbooking and stale-accept races **fail** (the double-confirm race still passes because of the unique key) |
| only the job-row lock removed | all pass: the locking `SUM … FOR UPDATE` alone also forces a fresh read. Both are kept as defence in depth. |
| the locks removed from `FarmJobController::update` | the edit race **fails** |

An earlier version of the race tests retried *after* the other connection had committed, so it passed even without
locks. It was replaced by the two-process version above.

**Added 2026-12-20:** `YourTurnTest` (7), `DoubleBookingTest` (5), `BookingCancellationTest` (4), `BookingCompletionTest` (4),
`OfferExpiryTest` (3), `WageGuidanceTest` (4), and 3 more races in `BookingConcurrencyTest`: one worker booked by two
farmers, both sides cancelling, and units changed while they are confirmed. Each of these 3 fails when the locks it needs are
removed. The migration was rolled back and applied again on the test database. The new screens were checked in Chrome with
sample accounts, in a mix of light and dark, phone and desktop width, and English and Bangla.

Not checked by Claude on 2026-12-05: the pages in a real browser (light/dark theme, phone width). All 17 F21 pages were rendered
in English and Bangla through HTTP tests with no errors and no untranslated headings. Mehrab still needs to check
them by eye (§12).

## 11. Pages and routes

Routes in `routes/modules/jobs.php` (IA.md §5.7). Views in `resources/views/worker-booking/` plus
`farm-jobs/_apply.blade.php`. Styles in `public/css/farm-jobs.css`, script in `public/js/farm-jobs.js`.

| Page | Route | Who |
| --- | --- | --- |
| Job details + apply form | `jobs.show` | worker (form), farmer (booked count + link) |
| My applications | `worker.applications.index` | worker |
| Application and negotiation | `worker.applications.show`, `farmer.jobs.applications.show` | both sides, roster members read only |
| Applications for a job | `farmer.jobs.applications.index` | the job's farmer |
| My groups, group, create, rename | `worker.groups.*` | workers |
| My bookings, booking | `bookings.index`, `bookings.show` | farmer, applicant, booked workers |
| Cancel, report finished, confirm finished (forms on the booking page) | `bookings.cancel`, `bookings.completion.store`, `bookings.completion.update` | farmer, applicant or leader |

## 12. Setup and manual demonstration

```bash
git switch mehrab/f21-worker-booking
composer install
php artisan migrate          # creates the six F21 tables; does not change existing data
composer check               # Pint, boot, MySQL, all tests
composer dev                 # http://127.0.0.1:8000
```

Accounts needed (register at `/register`; any mobile numbers): farmer **F**; workers **W1** (alone), **L** (leader),
**M1**, **M2**, **M3**; and an outsider **X**.

1. F posts a job: 4 workers, ৳700 daily.
2. W1 opens it, applies alone with ৳800. F opens Applications → counteroffers ৳650. W1 accepts. F confirms
   (1 booked, 3 left).
3. L creates a group, invites M1 and M2 by mobile number; M1 and M2 accept under **My groups**.
4. L applies for the job as the group, ticks M1, M2 and "I will work too" (3 workers), task wage ৳3,000 for the whole
   group. F counters ৳2,700; L accepts. F confirms: 4 of 4 booked, 0 left.
5. Make a second group (L invites M3, who accepts), post another job with 2 workers, confirm a single worker, then
   have the 3-worker group agree a wage. F's Confirm button is replaced by "Not enough places are left"; sending the
   form anyway (older tab) gives "Only 1 place(s) are left … Nothing was booked."
6. X opens `/worker/applications/<id>` or `/bookings/<id>` from step 2: 404. X cannot invite into L's group (404).
7. F edits the first job and lowers workers needed to 2: refused (4 booked). F changes the wage: the booking still
   shows the agreed wage.

Also check each page in light and dark theme, English and Bangla, and at phone width.

## 13. Requirements traceability

| SRS wording | Where |
| --- | --- |
| apply individually or through a group leader | `WorkerBookingService::apply`, groups (`WorkerGroupService`) |
| agree on daily, task-based or unit-based wages | `wage_offers`, `respond()` |
| farmers confirm bookings | `confirm()`, `FarmJobPolicy::manageBookings` |
| prevents bookings beyond the required worker count | §9, `BookingConcurrencyTest` |

## 14. Known limitations and open questions

- A booking is cancelled whole: one member of a group cannot cancel only their own place.
- If only some booked workers came, the final wage cannot be lowered for a daily or task wage. Do not confirm; use a complaint.
- A worker cannot take two short jobs on one date, because jobs have no hours (§9.1). A wrong
  booking must be cancelled first.
- A member who leaves a group stays on rosters already sent; the leader must withdraw that application.
- Job alerts are in-app only. No SMS, email or push messages are sent.
- Paying the final wage is not recorded.
- The Bangla text (178 strings) was written with Claude and needs a check by a Bangla speaker in the team.

## 15. Handoff to F22 (complaints)

A complaint can reference `bookings.id` (shown to users as `BK-<id>`) or, for unbooked disputes,
`job_applications.id` (`APP-<id>`). Both rows are permanent (never deleted), and a booking keeps the agreed terms,
headcount, work date, farmer and applicant even if the job or the group changes later. `BookingPolicy::view` shows
who is a party to a booking, so F22 can use it to decide who may complain.
