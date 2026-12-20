# F7 permission foundation (draft)

Base: staging `40c624f03db8c800a11ec9759d6273f5bfe0ba51`.

This unit implements cow-specific grants and revocation. It deliberately does not expose routes or record inseminations yet. The existing F6 cattle policy stays owner-only. Use the new policy explicitly for future F7 routes. Grants are idempotent and retain one row per cow/agent pair; regrant updates the current grant timestamp. This is not a full historical grant audit. Insemination correction history belongs to the next unit.

Grant and revoke reuse the F8 herd lock. Future service writes must acquire the same lock, re-read the cow, check the agent's role and active share, and call F9's confirmForRecording before persisting anything. Agents may only use external sire references initially; linked bulls would require an explicit additional owner-approved permission design. No new dependency.

Decisions for student/team review: only agents create services, farmers read; no self-sharing; active females only for new grants and service writes; archived shared cows can retain readable history; revoked shares lose access. No general herd access.

AI assistance: ChatGPT drafted this migration, model, service, policy and tests for student review. Record this accurately in docs/ai-usage.md before submission. PHP lint is not a Laravel test result. Integration tests remain unexecuted until the local MySQL 8.4 environment is available.

Final test command: `php artisan test tests/Feature/Insemination/CattleAgentPermissionTest.php`.
