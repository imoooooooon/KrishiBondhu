# F9 — Inbreeding Warnings

**Krishi Bondhu · BRAC University CSE470 · Group 8 · Emon · Sprint 4, ending 20 December 2026**

Repository path: `docs/features/F9-inbreeding-warnings.md`. This is a proposed implementation specification. Emon reports F8 implemented. The exact F8 reader, F7 service form, permissions and save transaction must be verified in the checkout. Section 17 defines acceptance tests, §§19–20 cover the demo, §22 is the copy-ready Claude Code prompt, and §24 is for implementation evidence.

## 1. What Emon should be able to demonstrate

Karim selects a cow and a recorded bull before a service is recorded. The cow's mother's father and the bull's father are the same registered animal. The app shows **Recorded relationship found**, explains both paths, and separately shows **Some family records are missing** if the bull's mother is unknown. Karim can choose another sire and run the check again.

Sajedul's F7 form must run this same check before saving the service. If the proposed sire is known only by a semen reference, F7 can still record that real-world case under its normal permissions. The person recording the service first sees that the sire's family could not be checked. The saved history shows what the app reported at the time, even if the farmer fills in missing parents later.

## 2. Requirement and boundaries

R9 calls for a **pre-recording check** of available family records through **three generations**, warning farmers and insemination agents about **shared ancestors** and **missing records**. The approved feature document also asks for a warning when the proposed sire is a close relative. R7 gives an agent permission-based access to record a service; R8 supplies farmer-recorded lineage. The sprint plan assigns F9 to Emon and the F7 integration to be coordinated with Sajedul.

Use the SRS mapping: `Cattle` and `InseminationRecord` models, `BreedingCheckPage` view and `BreedingCheckController`. Keep Laravel MVC, Blade, custom components, plain JS enhancements and MySQL. The team implements the comparison logic. The product communicates what is visible in its records. Clinical risk estimates, inbreeding coefficients, genetic diagnosis, breeding recommendations, parentage certification and automatic changes to the family tree are outside R9.

## 3. Sprint decisions

| Question | Proposed decision and reason |
| --- | --- |
| What counts as one generation? | For each selected animal, parents are G1, grandparents G2, great-grandparents G3. The selected animal is G0, used separately for direct-relative checks. |
| What establishes identity? | The same stable internal cattle record ID reached via verified F8 links. A name, tag, semen batch, photo or similar-looking KB ID is insufficient. |
| What counts as a relationship? | The two pedigrees contain a shared linked ancestor, or either selected animal appears in the other's ancestry within the limit. This detects a cow paired with her recorded sire even when his own parents are unknown. |
| What counts as missing? | A required branch ends in unknown, unlinked external text, or an unavailable record before all three generations have been covered. A completely external proposed sire makes his side uncheckable. |
| Does a warning prohibit recording? | R9 specifies a warning. Proposal: let an already-authorized F7 writer choose another sire or explicitly acknowledge the displayed findings and record the service. A permission failure, invalid pair or failed check prevents the write. |
| Where does the check live? | A farmer can preview from the cattle profile. The F7 service form uses the same result and enforces it on the server. Previewing alone creates no service record. |
| What is kept? | A minimal, immutable result summary for a committed F7 service/revision. Standalone previews require no permanent check table or herd-wide background scan. |

## 4. Contracts with neighboring features

| Feature / owner | Required integration |
| --- | --- |
| F6 / Emon | Reuse private identities, display IDs, role and archive rules, profile navigation and localized labels. A person may hold farmer and agent roles on the same account. |
| F7 / Sajedul | Reuse the real cow-specific share/assignment, authorized actor, bull/semen input, service creator, versioning, submission token and change history. Verify every path that creates a service or changes the pair. Preserve unrelated F7 fields. |
| F8 / Emon | Reuse its implemented, owner-scoped depth-3 reader with identities, paths and terminal states. Establish which synchronization mechanism actually protects pedigree edits. Keep farmer-only tree routes private. |
| F10 / Sajedul | Recording a service or showing a warning establishes neither pregnancy nor calf parentage. Leave these writes with F10/F8. |

If F7 is unavailable on this branch, implement the authorized farmer preview, F8 checker and tested save contract against a controlled fixture. Identify the missing production hook and owner in §24. F9 meets the pre-recording requirement only after a real F7 create flow exercises it. Never grant broader cattle access or introduce a parallel service-record module to fill this gap.

## 5. Actors, selections and disclosure

| Actor or input | Selection / eligibility | Information shown |
| --- | --- | --- |
| Farmer on own cattle | Own eligible cow plus an eligible bull from their authorized herd, or F7 external sire input | Pair, findings, and paths/names for records the farmer may view. Link only to authorized F6 profiles. |
| Assigned agent | F7 must authorize the cow and the proposed sire input for this operation. Show linked bulls only where the existing permission model or an explicit owner-approved pairing authorizes their use. | Pair identifiers already permitted by F7, warning types, depth and coverage message. By default keep unshared ancestor names, IDs, deep links and branch-by-branch details private. |
| Agent shared one cow only | No general herd picker. Use an authorized external reference if that is the only F7-permitted sire option. | Sire-side coverage warning. Do not accept a pasted foreign/private bull ID as a way around permission. |
| Unrelated farmer/agent or revoked share | Reject access on preview, submit and private history reads. The project's private-resource 404 applies. | No existence hints, results or hidden detail fields. |
| External sire / semen reference | Explicit input mode; retain F7's real text or identifier and validation limits. No global lookup by text. | “The sire has no linked family record.” The cow's recorded side may still be checked for gaps. |

For the proposed linked flow, use an active eligible female cow and a distinct recorded male bull under the applicable F7 rules. Confirm how F7 handles historical service dates and archived sires with stored semen; preserve authorized historical recording rather than blanket-rejecting archived ancestry. Archived **ancestors** with valid owner-scoped links count normally. If F7 has no linked-sire field, coordinate a minimal optional cattle FK with Sajedul. Keep the existing bull/semen reference for legacy and external records. If both fields are meaningful (e.g. linked bull **and** batch number), document which is identity and which is service metadata.

## 6. Information architecture and routes

The supplied handoff names the F6 **Connected records → `breeding-check.create`** entry. Its current URI, check submission route and F7 save route were not supplied. Inspect `php artisan route:list`, cattle/breeding route modules, `docs/IA.md` and the F7 controller first. Reuse planned contracts. Paths below marked *fallback* are proposals.

| Surface | Route behavior | Result |
| --- | --- | --- |
| Farmer standalone check | Existing named `breeding-check.create` GET, with current cow preselected if scoped binding allows | Private pair form. Preserve link back to the animal. |
| Evaluate proposed pair | Reuse matching planned route; fallback `POST /breeding-check/preview` behind auth, policy and throttling | Server-rendered findings. No service write or notification. |
| Agent/farmer F7 form | Existing service create/edit page per F7 policy; include **Check family records** within that form | Preserve date, fee, agent and other draft inputs. Reuse F9 result partial. |
| Record / correct service | Existing F7 create and pair-changing update endpoints | Authoritative recheck, warning acknowledgement when applicable, atomic F7 write plus result summary. |
| Reopen service | Existing private F7 detail/history | Show **At the time of recording**. A fresh preview is explicitly labelled as current. |

Use one ordinary HTML form with distinct submit actions or submitter intent where appropriate. Never nest forms. Standalone review can lead into F7 only for someone who already has F7 write permission. A user must still be able to preview, change the sire, acknowledge a warning, correct form errors and finish with JavaScript disabled. Keep semen references and private finding details out of query strings.

## 7. The result is two independent findings

| Verifiable relationship evidence | Coverage to G3 | Headline | Supporting text/action |
| --- | --- | --- | --- |
| Present | Complete | **Recorded relationship found** | Show permitted evidence and offer **Change sire**. |
| Present | Incomplete | **Recorded relationship found** | Show the evidence **and** a second warning naming the missing side where disclosure permits. |
| None found | Incomplete | **Family records are incomplete** | Say “Available records do not cover both families through three generations.” With an external sire, say that his family could not be compared. |
| None found | Complete on both sides | **No recorded relationship found within three generations** | State the depth and that the result uses recorded links. Keep the normal authorized F7 action available. |

An invalid pair has an input error and no assessment. A system/DB failure has a retry message and no assessment. A localized missing pointer or loop from the F8 reader is incomplete coverage; an outage or failed authorization is never downgraded to an acknowledgeable missing-record result. A result with incomplete coverage or a detected relationship requires acknowledgement on F7 save under this proposal.

## 8. Screens and plain-language copy

**Selection.** Show cow identity and farm tag/KB ID, then **Recorded bull** or **External bull or semen reference**. Scope choices before rendering. Show the current selection and the purpose of checking three recorded generations. Avoid fetching photos or rendering the whole F8 tree.

**Result.** Show the selected pair, findings in §7, then the shortest useful explanation. For the owner: “The same bull appears in both families: cow → mother → father; proposed bull → father.” For a limited agent: “The recorded families share an ancestor.” A direct-relative result can say “The proposed bull is recorded as this cow's father” when disclosure permits. If several paths reach one ancestor, list that ancestor once; additional allowed paths can be placed under a native details control. Example missing text: “The bull’s mother is not recorded, so that branch ends here.” Do not display a reassuring green badge in an incomplete state.

**Record.** Place **Change sire** and **Return to service form** beside the result. On warned submissions use an unchecked field, “I have reviewed the family-record warnings for this pair.” Preserve normal F7 language for the final **Record service** button. Users must see exactly which pair they are acknowledging. Saving a previously performed service does not constitute a recommendation about the pairing.

**History.** Show who recorded the service under F7's existing privacy rules, check time, depth, findings and whether warnings were acknowledged. Existing records without a snapshot display **No check recorded**. When a pair is corrected, keep the old revision and its own result.

## 9. Data contract and comparison algorithm

Conceptual internal inputs: authorized operation context, cow ID, and either a linked sire ID or F7 external sire reference. Output: depth 3, usable/unavailable assessment, direct relationship evidence, shared ancestor evidence, cow and sire coverage with terminal reasons, and `needsAcknowledgement`. Render separate owner and agent projections. Keep identity maps and raw external values off agent/client payloads unless F7 explicitly permits them.

1. Resolve and authorize the cow and selected source mode. Validate distinct eligible roots before reading their family records. A missing permission for a linked bull is an authorization failure. Never silently switch it to external mode.
2. Read each linked root through F8 to **depth exactly 3**. Expected positions per full tree: 2 parents + 4 grandparents + 8 great-grandparents = 14 paths. Each path uses ordered mother/father steps. Count positions, not distinct animals: pedigree reuse can fill two positions with one ID. If F8 omits holes, adapt its contract to represent the first missing edge accurately.
3. Build a map `ancestor_id → ordered list of paths` independently for each linked root. Use only verified linked IDs. Compare the two maps for shared identities. Separately test whether the sire root appears in the cow map or the cow root appears in the sire map. G0 is never a fourth comparison generation or a common ancestor by itself.
4. Track unknown/external/unavailable slots encountered at generations 1–3. Stop each broken branch once. If G1 mother is missing, do not invent six additional missing ancestors beneath her. A successfully read G3 position is complete for that path; its uninspected G4 parents are outside scope. Treat an external sire root as one unavailable side. Keep intact evidence from the other branches.
5. A linked ancestor repeated on distinct valid paths remains legitimate evidence, even when both paths are on one side. That alone produces no shared-family finding. If a node repeats **on its own path**, follow F8's cycle guard and yield incomplete coverage for that edge. Show only evidence obtained via valid paths.
6. Group shared matches by identity, preserve all relevant paths internally, and present the shortest evidence first with a deterministic tie-breaker. Give direct-relative evidence priority. Sort using IDs and paths rather than localized names so results and snapshots are reproducible.
7. Derive the two findings using §7. Identical free-text names, the same farm tag in different herds, and matching semen text never establish a common animal. No risk percentage, inferred relationship from breed or inferred safety from missing evidence.

**Worked example.** Cow C → mother M → father G; bull B → father G; B → mother unknown. Output: one shared ancestor G, cow path G2, bull path G1, sire-side coverage incomplete. **Counterexample:** C → father B with B's own parents unknown. Intersecting two ancestor sets alone yields no match; comparing the sire root with C's ancestry correctly reports direct relationship as well as incomplete coverage.

## 10. Language, accessibility and design

Use the established layout, select/radio controls, alerts, summary cards and text buttons with project tokens. Use headings, text and icons together for relationship and missing-record findings. Keep the result and next action visible on a 360 px screen. Display dates with the existing Asia/Dhaka helper and the app's Bangla-digit convention. After submission, focus the result heading or linked error summary. Announce enhanced updates once. Test normal submit without JS.

| English working copy | Bangla candidate for teammate review |
| --- | --- |
| Check family records | বংশের রেকর্ড যাচাই করুন |
| Recorded relationship found | রেকর্ডে আত্মীয়তার সম্পর্ক পাওয়া গেছে |
| Some family records are missing | বংশের কিছু তথ্য রেকর্ডে নেই |
| The sire has no linked family record. | প্রস্তাবিত ষাঁড়টির বংশের কোনো রেকর্ড যুক্ত নেই। |
| No recorded relationship found within three generations | তিন প্রজন্মের রেকর্ডে আত্মীয়তার সম্পর্ক পাওয়া যায়নি |
| I have reviewed the warnings for this pair. | এই জোড়া সম্পর্কে দেখানো সতর্কতাগুলো আমি পড়েছি। |

Use concrete relationship paths in the farmer view; avoid specialist abbreviations in production copy. Ask a fluent reader whether the Bangla wording distinguishes incomplete information from a completed check with no recorded match.

## 11. Laravel MVC implementation map

| Part | Responsibility |
| --- | --- |
| Cattle and F8 lineage reader | Provide scoped identities and path states at depths 1–3, including archived ancestors and incomplete terminals. |
| BreedingCheckController + Form Request | Load eligible choices, validate input modes, authorize operation, return `BreedingCheckPage` or the F7 result partial. |
| BreedingCheckService | Consume F8 paths, compare identity maps and roots, calculate coverage; produce a deterministic result and separately scoped display output. |
| F7 authorization and write service | Resolve current permission; call the checker on create and pair-changing correction; verify acknowledgement/freshness; save service, result and history together. |
| InseminationRecord / existing F7 history | Preserve the outcome as recorded and its relevant revision. Keep historical services with no assessment intelligible. |
| Blade and translations | Pair selector, result, evidence, acknowledgement and historical summary. No SQL, role inference or pedigree traversal in templates. |

Suggested methods: `assessPair(context, cow, sireInput)`, `summaryForViewer(result, viewer)` and the existing F7 save entry point. Follow names and return types in the real code. If authorized system-side computation reads deeper than the agent may browse, isolate that operation: check explicit root-sharing permission first, compute server-side, then return the limited summary. Never impersonate the farmer or open F8's owner-only profile/tree endpoints to the agent.

## 12. MySQL and historical evidence

Start with F7's actual service/revision tables and F8's indexed parent links. Do not duplicate the cattle graph, add a global semen registry, or keep a permanent row for every preview. Prefer adding a small structured summary to the existing service revision/audit event. If that is immutable already, reuse it. If a new relation is necessary, use one row per service revision, FK to that revision, unique revision key and normal restrictive history policy.

| Stored at service write | Intended meaning |
| --- | --- |
| Checked time UTC, rule version, depth 3 | Identifies the assessment taken before that write |
| Cow and sire input identity/mode via existing F7 revision | Distinguishes linked bull from a recorded external reference; avoid a second copy of sensitive text |
| Direct-related flag, distinct shared ancestor count, incomplete flags per side, limited reason codes | Reproduces the two historical findings independently of later F8 edits |
| Minimal historical evidence where justified | If keeping an example path, store relationship steps only or protected IDs inside the private revision. Do not require rendering today's tree to reconstruct yesterday's warning. |
| Acknowledged by / at when warnings present | Bound to the F7 writer who actually reviewed this pair; absent on a clean check |

Never populate old records with a retrospective “passed” value. Add nullable fields or a nullable revision relation and treat absence as **No check recorded**. A new or corrected pair must have a result. Non-pair corrections follow F7's history contract; explicitly reference the original assessment where still applicable. Avoid cascade changes to historical findings when an animal is renamed or archived. Only index actual lookups such as the record/revision FK; no index on every output flag.

## 13. Preview freshness and the F7 save transaction

A preview and a successful F7 write answer different questions. The preview shows the proposed pair now. The service record must describe what the user reviewed **and what was still true when it was saved**.

1. Render preview from server-derived lineage. Bind its receipt to the authenticated actor, cow, linked bull or normalized external input, operation and F7 record/revision if editing. Use the app's session or a signed short-lived token. Bind a server-derived digest of canonical paths/terminal states and rule version, including both roots. Use an opaque handle or authenticated digest; a signed but readable token must not carry private pedigree data. Support two tabs independently.
2. On every actual create or pair-changing edit, reauthorize current F7 permission, the cow and permissible sire identity. If missing confirmation for a warned result, return the result and preserve draft fields. A clean result may save after a fresh authoritative check under the repository's chosen review flow. Never accept a client “passed” flag, list of ancestors or reusable checkbox.
3. In F7's existing write transaction, synchronize with **the actual F8 lineage writer** and F7 share/revocation writers. The F8 proposal used an owner-row lock acquired before graph reads. Confirm the implemented lock order and isolation; take corresponding locks before current multi-generation reads and hold through commit. Coordinate locks for F7-linked sire permissions as applicable. Do not introduce a second, unrelated lock or rely on root edit versions alone: a grandparent can change without updating either root. If access spans owners under a real explicit grant, use stable owner order and each authorized scope.
4. Recompute the result, compare current evidence to the reviewed pair/result, then check acknowledgement when required. If something material changed, return a fresh review with **Records changed. Review this check again.** No service is saved on that attempt. The same numeric warning counts can conceal a different shared ancestor: compare evidence, not only headlines/counts. Keep stale errors, permission loss and missing data distinct.
5. Commit F7 service + version/history + F9 summary/acknowledgement atomically. Reuse F7 submission-token/idempotency handling; an authorized replay of the exact successful operation returns the original record. A changed payload with the same token conflicts. Preview does not consume the F7 create token. On calculation failure, transaction failure or denied share, save nothing.
6. Corrections that change cow, bull link or external identifier repeat the check. Editing a service fee alone does not retroactively replace the first assessment. Preserve the original revision. Test direct POST, no-JS flow and any alternate F7 write path so none can bypass the gate.

Distinguish missing lineage from an operational outage. An unlinked semen code is a valid incomplete assessment. A database timeout is a failed assessment; preserve the draft and offer retry.

## 14. Bounded traversal and performance

Each fully linked root has at most 14 ancestor positions within scope, or 28 for a pair. Reuse F8's deduplicated, per-generation batch fetches; retain original paths even when the DB fetches one animal once. Two separate F8 reader calls are acceptable if each stays bounded and respects the transaction. Do not load an entire herd for a pair, walk G4, individually lazy-load every displayed ancestor or render agent-visible profile cards just to assemble a warning.

Measure preview and authoritative save separately using a sparse pair and a complete pair. Record query count, dataset size and actual elapsed time if measured. Account for auth, grants and audit writes separately from ancestry reads. Compare one vs many known nodes at the same depth. Query count should follow generations instead of number of nodes. Use already-authorized, bounded picker queries or exact KB-ID resolution within eligible records. Avoid caching private lineage across actors or reusing a preview as a committed result.

## 15. Privacy and defensive review

Scope cow, linked sire, F7 service and any historical revision independently. Enforce policies for fresh requests, redirects, form validation redisplay and restored drafts. A valid cow share alone is insufficient authority to submit a private bull ID. If the agent lacks permission to use a linked sire, require an F7-permitted selection; never turn a rejected ID into an apparent external reference automatically.

Use session CSRF protection on submissions, allowlisted modes, server-resolved identities, escaped text and account-scoped throttles. Keep comparisons private, including any JSON responses, HTML data attributes and logs. Do not put names, foreign cattle IDs or raw ancestry maps into agent hidden inputs, error text, public URLs or telemetry. A foreign/unresolvable linked ID should give the same eligible-selection response without revealing who owns it. Filter historical evidence for the **current** viewer. An expired grant cannot be revived by an old token, open tab or known service URL.

Independent diff review should trace a request from the F7 route to its transaction and back to both owner and agent Blade views. Look specifically for a second unguarded writer, direct use of an owner-scoped presenter in the agent screen, or a historical summary recalculated from current F8 data.

## 16. States, errors and recovery

| Situation | User-facing response | Persistent effect |
| --- | --- | --- |
| No sire mode or invalid linked choice | Inline field error, preserve remaining F7 inputs | No assessment recorded |
| External sire is valid, but cannot be traced | Missing-sire warning and acknowledgement when recording | F7 may save record with an incomplete result |
| Relationship found and other branches missing | Both messages visible and one acknowledgement covering both | Result records both findings |
| Grant revoked before save | Project-private denial; do not redisplay protected details | No service or assessment created |
| Pair or pedigree changed after review | Fresh result and stale-review feedback | Old acknowledgement cannot authorize new evidence |
| Local branch damaged | Generic unavailable-branch warning; other valid evidence remains visible | Incomplete summary if the authorized user proceeds |
| Database or entire checker unavailable | “The family check could not run. Try again.” Preserve permitted draft fields. | No F7 record |
| Successful save followed by lost response | Reopen F7 history or retry the original request | Same service/revision, one assessment |

## 17. Acceptance and regression matrix

Use the designated MySQL test database, defined F8 graphs and F7's real routes. Assert result content **and** whether a service/revision/acknowledgement was persisted.

| ID | Test | Observable result |
| --- | --- | --- |
| T01 | Recorded pair sharing a parent, grandparent and great-grandparent in separate fixtures | Finds each identity at G1, G2 and G3, with correct paths. |
| T02 | Only common identity occurs at G4 on either side | Outside the comparison: no shared-ancestor finding. A G3 boundary alone never triggers missing-data feedback. |
| T03 | Proposed sire is the cow's father; reverse case where cow is an ancestor of proposed sire; use a G3 direct case too | Direct-related finding even with no shared ancestor IDs in the two ancestor maps. |
| T04 | Two half-siblings share one recorded parent. Other parent's slot is unknown. | Shared parent and missing records appear together, including on F7 review. |
| T05 | One ancestor appears twice through distinct paths on the cow side only; then link it on the sire side as well | First fixture has no cross-family match for it. Second reports one distinct shared ancestor while retaining each path. |
| T06 | Both pedigrees fully populated to G3 with distinct identities across sides | Bounded no-recorded-relationship message; no missing warning, no G4 read or acknowledgement requirement. |
| T07 | Missing parent at G1, missing edge at G3, external F8 parent, and external proposed sire | Missing reason and side correct; one terminal gap per broken branch. Never describe an external sire as unrelated. |
| T08 | Two external references spell the same name/semen ID. Two linked animals have identical nicknames but different IDs. | Text collisions produce no match. |
| T09 | Valid archived shared ancestor; corrupt cyclic branch or unresolved pointer in an isolated reader fixture | Archived animal contributes evidence. Bad branch terminates without looping or exposing private data. |
| T10 | Same selected animal twice, mixed/invalid sire mode, ineligible sex or forged unshared bull | Reject invalid input/scope. No F7 write and no fallback based on a foreign ID. |
| T11 | Owner preview, legitimate scoped agent, unrelated farmer/agent, farmer+agent account and revoked share | Correct scopes on preview, save and history. No agent access to owner-only F8 pages, ancestor identifiers or private picker options. |
| T12 | Real F7 create uses a warned external or linked pair; send directly without review, then acknowledge a genuine result | First action shows warning without saving. Authorized acknowledged action saves one service with result and correct actor. |
| T13 | Preview, change sire/semen reference, submit old acknowledgement. Repeat after a G2 ancestor swap that leaves warning count unchanged. | Re-review required. New evidence or changed input cannot reuse previous acknowledgement. |
| T14 | Overlap a lineage correction or permission revocation with F7 save using two committed MySQL connections | Outcome is consistent with one serial order. If the edit/revocation wins, old evidence/permission cannot commit the service. |
| T15 | Retry a committed F7 submission, submit same token with altered data, and simulate write failure between F7 service and F9 summary | No duplicate records, rejected mismatched replay, and complete rollback on failure. |
| T16 | Change pair on an existing F7 record; edit fee only; reopen a legacy record with no check | Pair change has a new assessment and preserved revision. Fee edit leaves prior evidence identifiable. Legacy reads “No check recorded.” |
| T17 | Current F8 lineage later changes; agent attempts to view old owner detail or use a receipt from a different login or edit operation | Historical result stable, disclosures stay scoped, receipt misuse denied. |
| T18 | Compare sparse/full graph query counts; force actual reader failure separately from missing data | Bounded reads, genuine failure blocks save, no erroneous clean outcome. |
| T19 | English/Bangla, 360 px, keyboard, screen reader where available, no JS, changing sire from a populated F7 form | Distinct warnings understandable; pair identity and draft fields retained; no inaccessible required control. |
| T20 | Run F6, F7, F8 and full project checks; rerun local demo fixtures after correcting a demo pedigree manually | Existing authorized workflows continue; seed rerun preserves manual links, shares and service history. |

For T14 a sequential stale-token test covers only one ordering. Use separate DB connections with controlled overlap and inspect committed rows after both complete. For T12 distinguish actual integration through F7 from service-level tests. If F7 or browser/concurrency tooling is unavailable, report exactly what was exercised.

## 18. Manual evaluation and viva

Give a teammate the cow and two candidate sire references. Ask them to explain which record occurs on both sides, what the app could not compare, whether both findings can be true, and what changes when they switch to an external sire. Ask another teammate signed in as the agent to complete a permitted F7 service using only visible navigation. The agent should be able to explain the warning without identifying an ancestor the farmer never shared.

| Viva question | Demonstration |
| --- | --- |
| Why is intersecting two sets insufficient? | Show the cow's recorded sire as the proposed bull when his own parents are unknown. |
| Why isn't a repeated ancestor always a match? | Show the same ancestor on two cow paths only, then add a valid link on the bull side. |
| Why stop at G3, and when is coverage complete? | Follow one root-to-great-grandparent path and show that no G4 data is required. |
| What if a semen batch has a familiar name? | Show the explicit external mode and missing-sire warning. Explain the role of stable identity. |
| How does F9 protect the farmer's herd while warning an agent? | Compare owner and agent output and follow the permission checks in the controller and F7 transaction. |
| What if the farmer corrects a grandparent after preview? | Show stale review, then compare the saved historical summary with a fresh preview. |

## 19. Local demo fixtures and sign-in

The project handoff lists **Karim Mia**, farmer, phone **01700000001**, and **Salma Khatun**, farmer/worker, **01700000002**, using local demo password `password`. Confirm them in `docs/demo-assets.md`. Obtain the actual seeded insemination agent and legitimate cow/share from F7; record verified credentials and scope for the local walkthrough. Do not invent an agent phone number or enable broad access for the demo.

| Fixture | Graph or input to prepare | Expected display |
| --- | --- | --- |
| A · Shared ancestor plus missing records | In Karim's herd use eligible female C, her linked mother M, M's father G, and eligible male B with father G and unknown mother | One shared ancestor via G2/G1 and a missing-record warning |
| B · Direct relative | Choose C and her own recorded father S from a compatible F8 fixture | Direct relationship found even if S has no linked parents |
| C · External sire | Keep C and enter a clearly synthetic local reference such as DEMO-SEMEN-09 | Sire-side records unavailable; no guessed linked bull |
| D · Fully recorded, no match | Create deterministic disjoint depth-3 pedigrees in test factories. For a live clean-result demo, provide an explicitly local opt-in fixture if the normal herd is too small. | Both sides complete through G3 with no recorded match |
| E · Scoped agent | Use the real F7 share for the demo cow. Use only a permitted sire selection; use external mode where the share allows just the cow. | Agent can receive the appropriate warning but cannot browse the farm's tree |

Reuse F6/F8 local cattle and their photos. Inspect the actual graph before adding fixtures. If existing animals cannot form a valid family, add the minimum clearly identified demo cattle through the project's seeding rules and F8 validations. Use stable keys, local-only environment guards and one-time initialization for demo edges. Rerunning must not recreate cleared links or shares, duplicate historical services or overwrite student edits. Store verified KB IDs, sign-ins, route entry and expected result in the local demo docs. No extra photo downloads are necessary for this feature.

## 20. How Emon tests it in the app

1. Verify the local database, apply pending migrations with `php artisan migrate` and run the documented local seed setup. The handoff lists `php artisan db:seed --class=DemoSeeder` and `php artisan kb:demo-cattle seed`. Confirm the current F7/F8/F9 demo commands before documenting them.
2. Sign in as Karim. Open **My cattle → fixture C → Connected records → Breeding check**. Select B and run the check. Read the two paths to G and the separate missing-bull-mother message. No service should have appeared in F7 history.
3. Select the cow's own recorded father S and run again. Verify the direct-relative warning. Switch to the external semen reference and verify the missing-sire wording. Try fixture D or its automated test to see the complete/clean message.
4. In a separate browser session sign in as the actual F7 agent. Open the permitted cow's service form, enter ordinary service details and check the proposed sire. Review any warning, keep the draft values, then record the service. Refresh and verify exactly one service and its dated check summary. The agent should see only the permitted explanation.
5. Start a second permitted preview. In Karim's session change a relevant ancestor through F8. Submit the old preview. Verify the app asks for a new review if the evidence changed. Restore only the intended local fixture through the normal UI where appropriate.
6. As Salma try a copied private check/history URL for Karim's cow. Confirm denial. Repeat the external sire flow in Bangla on mobile width with JS disabled. Record the checkout commit, actual route names, KB IDs and tests actually run.

## 21. Implementation order and team workflow

1. Follow `AGENTS.md` and `docs/workflow.md`. Locate the real Sprint 4 F9 issue, use the `emon/` branch convention, inspect current staging and worktree, preserve unmerged work. Inspect F8's implementation record and the current F7 integration with Sajedul.
2. Trace one F7 create, one correction and one permission revocation to their actual writers. Record the named preview route, actor/permission matrix, F8 return shape and locking convention. Identify whether F7 has an optional bull link, external reference, revisions and demo share.
3. Build the pure comparison and fixture tests first. Wire the authorized F8 reader and farmer preview. Integrate the same service into the F7 form and save transaction; add the smallest additive history migration necessary. Verify legacy reads before seeding.
4. Add agent projection, stale-review handling, bilingual UI, demos and integration tests. Coordinate shared cattle/F7 routes, permissions, service forms, translations and seeders under the repo's team workflow. Avoid changing other sprint features.
5. Run focused tests on `krishibondhu_test`, `composer check` and the browser/real concurrency checks that are available. Update `docs/IA.md` §5 and change log, `docs/srs.md` R9/revision, `docs/architecture.md` where contracts changed, `docs/demo-assets.md`, `docs/ai-usage.md` and §24.
6. Prepare a reviewable PR into staging, note teammate migration steps after pulling, and follow the student-confirmation rule before an agent-performed merge. Report any missing F7 integration explicitly at the sprint review.

## 22. Copy-ready prompt for Claude Code

Place this document at `docs/features/F9-inbreeding-warnings.md`, then send this prompt with repository access.

~~~text
I am Emon (branch prefix emon/). Implement my final assigned feature, Sprint 4 F9 / R9 Inbreeding Warnings, using docs/features/F9-inbreeding-warnings.md. I implemented F8; F7 belongs to Sajedul. The check must run before a real insemination service is recorded and warn separately about shared/direct relationships and missing family records through three generations.

Read AGENTS.md, CONTRIBUTING.md, docs/workflow.md, project context, architecture, design system, IA, SRS, setup, third-party, demo-assets and AI-usage docs. Read the F6/F8 specs and implementation records, real F7 spec/code/share/audit contracts and this F9 spec. Inspect current branch, worktree, actual routes and middleware, Cattle identities, F8 path reader and transaction locks, F7 create/edit writers, grant/revocation, form components, migrations, translations, seeders and tests. Follow the actual issue/branch workflow, preserve teammate work and coordinate shared changes with Sajedul.

Before editing, give a short map of routes, F7 authorization for each root, where the linked bull or external reference comes from, F8 data shape, the atomic save hook, audit storage and shared files. Continue with routine reversible F9 work. If F7 is genuinely missing, finish the authorized preview and reader/contract tests, identify the exact outstanding integration, and report its status honestly. Keep Laravel MVC, MySQL, Blade, plain JS and the existing custom design. Implement the assessed logic in project code.

Build the profile preview and embedded F7 check. Reuse actual F8 paths to depth 3. Compare linked ancestors by stable identity; separately detect either selected root appearing in the other's ancestry. Count shared identities once, retain distinct valid paths, handle unavailable/cyclic branches safely, include eligible archived ancestors and distinguish missing data from the G3 boundary. An external semen/bull reference stays external. Allow both findings at once. A clean result is limited to recorded relationships within three generations. No guessed links, numerical risk score or medical recommendation.

Authorize cow and sire use on every preview, save and history read. Apply actual F7 consent and roles. Keep F8 owner-only. Agents get only the permitted warning projection; inspect markup, errors and client state for unshared identities. Preserve F7 fields, no-JS operation, keyboard/mobile use, light/dark and English/Bangla copy.

Reassess under the real F7/F8/grant transaction and lock conventions before create or pair-changing edit. Bind review and warning acknowledgement to actor, operation, pair and evidence, checking ancestor changes beyond the root versions. Reject stale acknowledgements and revoked grants. Keep F7 idempotency and atomic history. Preserve the original minimal result in a committed service revision. Legacy records display No check recorded. Do not persist standalone checks or replace old snapshots with a live recomputation.

Use §17 tests on the designated MySQL database. Exercise direct relatives, common ancestors at the depth boundary, fourth-generation exclusion, external sire, incomplete plus related, complete disjoint pedigrees, private agent projection, changed grandparent, grant revocation, direct F7 POST, true overlapping transactions where available and save rollback. Run F6/F7/F8 regressions and composer check. Verify the §19–20 local demo, give actual KB IDs and the real F7 scoped agent login, and report which browser, Bangla, concurrency and query checks actually ran.

Independently review your diff and fix material issues. Update living docs, AI disclosure and §24. Finish with a Start here demo, migrations and seed commands, actual routes and accounts, tests/results, unverified items, deviations, viva explanation and a PR description for staging. Follow the student-confirmation rule before an agent-performed merge. Leave release/deployment to the team and keep development data intact.
~~~

## 23. Sources and verification points

- Group 8 approved feature document, *Inbreeding Warning System*; Group 8 SRS §4 R7–R9. These establish the actors, pre-recording timing, three-generation limit and two warning categories.
- *Krishi Bondhu: remaining features, Sprints 2–4*, pp. 1–2; December project handoff `context(1).md` §§3, 6 and 7. These identify Emon, Sajedul, the F7 form, F8 dependency, connected-records route and local cattle setup.
- F8 feature specification §§5, 13 and 14 defines the prior design for permissions, locking, path evidence and incomplete branches. Verify F8's actual implementation record plus F7 routes, grant scope, save history and demo assets before coding.
- Framework policy and transaction references. [Laravel authorization](https://laravel.com/docs/13.x/authorization) · [MySQL 8.4 InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html)
- Accessible result/error feedback. [W3C WAI form notifications](https://www.w3.org/WAI/tutorials/forms/notifications/)

## 24. Implementation record

**Status: completed (issue #57), built 2026-12-05 with Claude Code at Emon's request (see
[ai-usage.md](../ai-usage.md)), merged into `staging` by PR #58.** The farmer's check and the recording contract are
built and tested. Since F7 (Sajedul, PR #106) the check also runs before a service is recorded or its pair corrected,
in F7's own form, with agent access through F7's shares (§24.7). One limitation remains, listed in §24.6.

### 24.1 What was found before building

- **F7 is not built.** `cattle.inseminations.*`, `inseminations.*`, `cattle.agents.*` and `agent.*` are all on
  `PlannedController`; there is no `InseminationRecord` model, service table, share table or Sajedul branch for F7.
  Following §4, no parallel service-record module was created and no cattle access was widened.
- **F8 reader:** `LineageService::ancestors($root, 3)` returns every position (path, side, state linked | external |
  unknown | unavailable, cattle id) with one owner-scoped query per generation; a broken or looping link becomes
  "unavailable" and ends its branch. **F8 lock:** `LineageService::lockHerd()` locks the owner's `users` row before any
  parent change and before F6 sex/birth-date edits.
- **Routes:** `breeding-check.create` (GET `/breeding-check`) and `breeding-check.store` (POST `/breeding-check`) existed
  as planned routes, and the F6 profile already linked to the create route.

### 24.2 What was built

- `BreedingCheckController` (create, store) and `BreedingCheckRequest`; routes behind `auth`, the POST with the Farmer
  role and `throttle:30,1,breeding-check`. The page (`resources/views/breeding-check/create.blade.php`) shows the result
  above the same filled-in form ("Change sire" = choose again); nothing is saved. Accounts without the Farmer role (for
  example an agent) get an explanation and no herd pickers; their POST is 403.
- `BreedingCheckService`:
  - `resolvePair()`: the cow is one of the farmer's **active females**; the sire is one of the farmer's **males**
    (archived too: stored semen) or an external reference. A foreign or ineligible id gets the same message as a wrong choice.
  - `assess()`: ancestor maps `id → paths` for both roots (depth 3); **direct** findings when a root is in the other's
    family (catches the cow's own recorded father); **shared** ancestors by id, listed once with every path, shortest
    first; **gaps**: every non-linked slot at G1–G3, once per broken branch; an external sire is one uncheckable side.
    `related`, `complete`, `needs_acknowledgement` (related or incomplete) and a `digest` over both full families.
  - `summaryFor($result, owner)`: the owner sees names, KB IDs and paths ("Sultan … appears in both families: the cow’s
    father, mother’s father; the bull’s father."); the limited (agent) view says only "The recorded families share an
    ancestor." and which side is incomplete.
  - Review binding: `rememberReview()` / `reviewedDigest()` keep, in the session, the actor, cow, sire (id or hashed
    normalised reference), digest and a 30-minute expiry, per token (two tabs = two reviews).
  - **Recording contract for F7** `confirmForRecording($actor, $cow, $sire, $reviewedDigest, $acknowledged)`: call it
    inside F7's save transaction, before writing the service. It takes the F8 herd lock, re-runs the check, throws
    `BreedingCheckException::changed` if the digest differs (any slot, not just the headline) or no review was given,
    `::needsAcknowledgement` if there are warnings and the box was not ticked, and returns the summary to store:
    `rule_version, depth, checked_at, sire_mode, direct_related, shared_ancestor_count, cow_incomplete, sire_incomplete,
    reason_codes, acknowledged_by, acknowledged_at, digest` (no names or paths, so it reads the same after F8 edits).
- No migration: previews are not stored (§3), and the stored summary belongs in F7's service/revision table, which
  does not exist yet.

### 24.3 Decisions and deviations

- Archived cows cannot be checked as the cow (an active cow is served); archived bulls can be the sire; archived
  ancestors count normally.
- External references are compared only for review binding (spacing and case ignored); they never match anything.
- The clean message is only shown with complete coverage and always says "within three generations".
- The page uses POST and renders the result directly (no redirect), so references and findings stay out of URLs.
- Fixture D (fully recorded, no match) exists in the tests only; the demo herd is too small for 28 ancestors.

### 24.4 Demo (local only)

`php artisan kb:demo-cattle seed` adds **A-08 Badshah** (father Sultan A-07, mother not recorded), linked once under the
manifest flag `breeding`. As Karim (01700000001): Moni (A-01) × Badshah → relationship (Sultan on both sides) and
missing records; Moni × Sultan → direct relative (her father, and her mother's father); Moni × `DEMO-SEMEN-09` →
incomplete. Details: [demo-assets.md](../demo-assets.md#f9-breeding-check-karim-01700000001).

### 24.5 Evidence (what actually ran)

- **Feature tests** on `krishibondhu_test` (`tests/Feature/BreedingChecks/`, 23 tests): T01 (shared parent, grandparent,
  great-grandparent with paths), T02 (G4 only: no match, G3 is not a gap), T03 (bull = cow's father with unknown parents;
  cow = bull's mother; G3 direct), T04 (relationship + missing together), T05 (one-sided repeat, then one shared with both
  paths), T06 (28 disjoint ancestors: bounded clean result), T07 (one gap per broken branch, external parent text,
  external sire), T08 (same nickname / same semen text: no match), T09 (archived ancestor counts, loop ends its branch),
  T10 (foreign, male, archived, same-animal, mixed-mode inputs), T11 (agent role, guest, limited summary without names,
  ids or paths), T12/T13 (acknowledgement, stale digest after a same-count swap, no review), T17 (review bound to login,
  cow, sire, time), T18 (0 queries for no parents, 6 for 28 ancestors), T19 (Bangla), throttling, and the demo pairs.
  The demo-command test was updated for the 14th animal.
- **Two-connection test (T14):** a parent change holding the herd lock (uncommitted) made the recording wait; after the
  commit, the recording with the old review was refused and the fresh result showed the new relationship.
- **`composer check`**: passed, 682 tests.
- **Signed-in smoke run** (no JavaScript, dev server, `curl`): Moni's profile links to `/breeding-check?cattle={id}`
  with Moni preselected; Moni × Badshah, Moni × Sultan and Moni × `DEMO-SEMEN-09` gave exactly the results in §24.4;
  Salma sending Moni's id was refused without any mention of Moni.

### 24.6 Not done or still open

- **Linked bull inside the service form:** F7's sire input is a text reference only, so in the service form the sire
  side is always reported as not checkable (the cow's side is still checked for gaps). A recorded bull's family is
  compared on the farmer's breeding check page. Adding a linked-bull choice is F7's input (Sajedul).
- **Older services without a check** show no check section in F7's history, instead of "No check recorded" (§8).
- **No real-browser check yet** (360 px, light/dark, keyboard, screen reader). Bangla strings (54) are drafts.

### 24.7 F7 integration (added 2026-12-20, after PR #106)

Verified in the code, not written by Emon: `InseminationRecordService` (new service) and `InseminationCorrectionService`
(pair-changing correction) call `assess()` and `summaryFor(..., owner: false)` for the agent's review,
`rememberReview()` / `reviewedDigest()` to bind it, and `confirmForRecording()` inside the save transaction; the
returned summary is stored as `breeding_check` on each version and shown in the service history as the check at the
time of recording. F7's tests cover review and acknowledgement before saving, changed references needing a new review,
stale versions, and revoked agents (`tests/Feature/Insemination/`).
