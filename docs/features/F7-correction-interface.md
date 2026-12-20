# F7 correction interface (T5C)

Scoped UI integration: the existing correction and review services remain responsible for authorization, version locking, input validation and revision storage. The owner can view every record for their cow; an agent with active permission can view only their own records. Only the original authorized agent may correct a record. Unchanged sire references retain the prior check; changed references require a new review and acknowledgement. No additional database migration is required.

Student review: trace the request from `inseminations.update` through `InseminationReviewFlow` and `InseminationCorrectionService`. Explain why the version field is not trusted, why the check is repeated under a transaction, and why other agents cannot view a revision. Review the code and record actual test outcomes and AI assistance in `docs/ai-usage.md` before opening the PR.

Manual checks: change a demo cost from 500 to 450, confirm previous value and reason from farmer view, deny farmer edit and revoked agent access, change the external sire and require a new review. Run the focused test suite on the separate MySQL test database. Agent-wide records listing and linked-sire selection are outside this patch and remain pending.
