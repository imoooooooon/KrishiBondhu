# F7 T3: Correction history (implementation draft)

Base: staging 40c624f + F7 T1 + F7 T2. Install in order. T3 replaces only the new T2 InseminationRecord model to add a revisions relationship. No existing staging files are replaced.

## Decisions to review
- Only the original recording agent may correct a service, while their share remains active and the cow remains eligible for service. The farmer reads history, not edits it.
- Each correction requires a reason and the current version. The service row retains current values; the revision table holds the complete superseded service fields, prior F9 summary, old version, correcting user and timestamp. No delete or edit endpoint for revisions is planned. This is application-level history, not database-level tamper proofing.
- Owner/cow/record locks serialize corrections and permission revocation. The history insert and current update share one transaction. Stale forms are rejected, no-op edits produce no revision. A changed external sire reference requires a fresh F9 review and acknowledgement. Unchanged references preserve the historical check rather than replacing it with today's assessment.
- Controllers must authorize reads of both records and revisions through the T1 policy; never expose snapshots as public JSON. UI, translations, routes and final SRS/AI usage integration remain to be done.

## Verification and AI disclosure
ChatGPT assisted with migration, model, correction service and test draft. Student must review the decisions, code and tests and record this assistance in docs/ai-usage.md before submission. PHP lint and ZIP integrity checks run during packaging; the six Laravel tests are prepared, not executed. Run the complete F7 suite on the project's MySQL 8.4 test database during final verification. No claim of runtime success is made.
