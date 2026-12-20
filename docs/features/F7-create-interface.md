# F7 — New service form (T5B)

Scoped assistance for the student's new-record interface. The HTTP controller delegates review and recording to T2/T4; no new breeding algorithm or schema. Existing named create/store routes are kept. The dashboard links to the existing shared-cattle workspace.

Student review before commit: trace `create` authorization, the review POST (no write), the save POST, the herd-lock and F9 recheck inside `InseminationRecordService`, and the restricted summary. An unchecked or stale review must not save. Refreshing history must show the saved service once. Test both language settings, a revoked agent, and a farmer who attempts to write. External sire references only; no linked bull selection. Edit/show/update and all-agent record routes remain planned; correction UI is a separate student implementation task.

AI assistance: ChatGPT supplied a scoped dashboard link, controller/view wiring and proposed HTTP tests. Student must review/adapt and document actual review in `docs/ai-usage.md` before PR; do not mark tests executed until run. Shared dashboard and cattle routes require team coordination. The SRS must not be marked complete yet.
