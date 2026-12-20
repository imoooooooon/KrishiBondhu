# F10 — Pregnancy and calving tracking

Requirement: R10 in `docs/srs.md`. Owner: Mir Mohammad Sajedul Islam (`sajedulislam5840`).

## Workflow

From an owned cattle profile, open Pregnancy records. Register a pregnancy check for a female animal; optionally link its own insemination record and schedule checkup/calving dates. The history page lists previous checks. An active record can be edited; a confirmed record can be closed by recording an actual calving date. Closed and archived records are readable but not editable. Other farmers cannot read or change them.

The existing transactional services enforce lifecycle rules, one active pregnancy per animal, stale-version protection, and reminder synchronization. A closed pregnancy removes pending pregnancy reminders, not completed history. Removing the next checkup date removes the pending checkup reminder. As implemented in the earlier synchronization rule, completed reminders are retained and not recreated for that event even if a date is edited. Reminder notifications are inside the website; this feature does not send SMS or email.

## MVC and routes

- Models: `PregnancyRecord`, `Reminder`, `Cattle`, `InseminationRecord`.
- Controllers: `PregnancyReadController` for history, details and forms; `PregnancyWriteController` delegates validated writes to the pregnancy services.
- Views: `resources/views/pregnancies/` (shared create/edit fields, list, details and calving form).
- Routes retain the existing F10 names in `routes/modules/cattle.php`; reminders use the existing reminder routes.

## Verification and known limitations

Before release: run `composer check` against the supported test database or verify the equivalent GitHub CI check. Manually open the cattle profile, register a pending check, confirm it, check reminder creation and rescheduling, record calving, check reminder cancellation, and inspect history. Verify a second farmer cannot access the record, archived animals remain read-only, and check English/Bangla and mobile layout. Do not mark browser verification as performed until it has actually been done.

Earlier F10 service tests passed in PRs #123 and #127. Final integration tests and browser checks require verification on the final branch; local database testing was deferred because of the local MariaDB migration compatibility problem.

AI assistance: ChatGPT contributed schema/model/policy/request/service/test patches, route and Blade integration, draft translations and documentation. Sajedul selected the lifecycle and reminder rules, applied patches and ran local syntax/Pint checks on the earlier changes, and managed commits and pull requests. Sajedul must review and understand the implementation, verify the final behaviour and be able to explain or modify it in the viva. See `docs/ai-usage.md`.
