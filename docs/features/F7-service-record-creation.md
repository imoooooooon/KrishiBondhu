# F7 T2 — Service record creation (implementation unit)

Base: staging 40c624f. Requires F7 T1 permission foundation. This unit is not a complete feature: no web routes, controllers, screens or correction history yet.

- `InseminationRecord` stores the cow, authenticated agent ID and name snapshot, actual service date, external bull/semen reference, BDT cost, notes, submission token, version and F9 summary.
- `InseminationRecordService` validates date, cost and reference, authorizes cow-specific access, locks the herd and cow in F8 order, checks access again, and calls the existing F9 review/confirmation contract inside the transaction. Only a successful check can create a record. Repeated submission tokens return the existing record. External references deliberately do not reveal or link the farmer's private bulls; linked-sire permissions remain a separate scope decision.
- An external sire always has incomplete coverage. Acknowledgement records that the warning was reviewed, not that breeding is safe. No pregnancy or parentage is inferred.
- Decisions for student review: agent-only creation, external references, no future service date, BDT nonnegative cost with up to two decimal places, date cannot precede a known birth date. No new dependency.
- T3 must add append-only correction history and version checks. The final controller must use these methods and handle F9 exceptions without losing form fields. Do not expose unrestricted model writes.

Verification: PHP syntax and ZIP integrity checked in the assistant environment. Five Laravel tests are supplied but not executed there; run on MySQL 8.4 after combining T1 and T2. Final browser verification pending. AI assistance: ChatGPT drafted this implementation unit and tests; student review and repository AI usage log update required before commit.
