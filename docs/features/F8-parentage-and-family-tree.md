# F8 — Parentage and Family Tree Tracking

**Krishi Bondhu · BRAC University CSE470 · Group 8 · Emon · Sprint 2 · 3 December 2026**

Repository path `docs/features/F8-parentage-and-family-tree.md`. The two existing routes are in §6, the write and read algorithms in §§13–14, the demo in §§19–20, and the Claude Code prompt in §22.

## 1. What Emon should be able to demonstrate

Karim opens a calf in **My cattle**, selects its recorded mother, and enters a semen reference for its father. The family tree shows the mother as a link, her recorded ancestors by generation, and the father's reference as the end of that branch. Opening the mother's profile leads back to the calf through **Calves**. Archiving the grandmother preserves her place in the tree. Salma, signed in to her own farm, cannot see Karim's family records by opening a copied link.

R8's assessed behavior is the combination of **linking existing cattle under valid parentage rules** and **traversing those links across generations**. The user reports F2 implemented. The 3 December staging handoff supplies the F6 schema and route baseline. Verify changes since that handoff in the actual checkout, particularly Sajedul's F7 work. This document is a proposed build and evaluation plan.

## 2. Existing product contracts

- F6 uses one private `cattle` table. Internal `id` is the relational key. `public_id` is the stable ULID displayed through `displayId()`. Nicknames and farm tags can change. Use internal IDs for relationships and the existing title/ID helpers for people.
- Every animal belongs to one `farmer_id`. F6 supports female, male and unknown sex, exact/estimated/unknown age, archiving, owner-only photos and an integer edit `version`. `mother_details` and `father_details` already contain nullable farmer-entered text up to 300 characters.
- Use Laravel 13, PHP 8.4, MySQL 8.4 InnoDB, Blade, existing semantic CSS and optional plain JS. Use the session, role and policy conventions already in F6. The team builds assessed graph logic itself. A server-rendered list can present the entire tree.
- Sprint 2 ends **5 December 2026**. Follow the current issue, branch, CI and staging PR workflow. Main is deployed manually on AWS and has existing data. Run pending migrations after pulling staging and checking the local database target.

## 3. Product decisions

| Question | Sprint 2 decision | Reason |
| --- | --- | --- |
| Where do I edit parents? | On the calf's family-tree page. F6 profile points there. | One place for the farmer to review and change both branches. |
| Who can be linked? | An active or archived animal in the same owner's herd. Mother requires female, father requires male. | Archived parents still have offspring. Known sex gives a check the current data can support. |
| What if the parent is elsewhere? | Keep a free-text external reference, including a bull or semen ID. | A reference is useful even when a local profile does not exist. |
| What about dates? | Require an earlier birth date only when both dates are exact. Indicate uncertainty for estimated/unknown dates. | A farmer's age estimate cannot establish the exact order of two births. No arbitrary minimum breeding age. |
| How much is visible? | Parents, grandparents and great-grandparents, plus a paginated list of direct calves. | Three ancestor generations meet the planned F9 read requirement. Direct calves allow downward navigation. |
| What does saving change? | Both parent slots commit together. A material change increments the calf version once. | Each edge is stored on the calf. A parent's own profile fields remain the same. |

## 4. Sprint boundary and neighboring features

**Core** includes the two links, preservation of legacy references, owner-only picker and navigation, cycle and chronology checks, three-generation view, direct offspring, accessible bilingual forms, and reproducible demo evidence. The farmer can add, replace or clear each slot independently. The same rules apply to older records and newly registered cattle.

**Later options** include a printable pedigree, zoomable diagram, parent-change audit log and advanced descendant browsing. F9 owns inbreeding warnings. F8 records farmer-reported ancestry without certifying parentage or drawing breeding conclusions.

| Owner | Contract |
| --- | --- |
| F6 / Emon | Reuse private profiles, image access, IDs, archive state, age data and concurrency version. F6 registration still accepts external parent text. |
| F7 / Sajedul | A semen ID may be stored as an external father reference. An insemination event alone establishes no calf or confirmed sire. A later farmer-confirmed link goes through the F8 write service. |
| F9 / Emon | Read the same ancestor from every applicable path, including shared ancestors and incomplete branches. Receive structured IDs/paths, never infer identity from matching free text. |
| F10 / Sajedul | After a recorded calving, the authorized farmer workflow can pass the actual mother and calf to the same parent-update service. Preserve the father slot using the explicit keep operation. |
| Multi-role accounts | Farmer ownership governs both F8 routes. Any future agent use through F9 needs its own scoped authorization and disclosure design. Sharing a single animal with an agent must not grant browsing of the whole herd. |

## 5. Navigation and permissions

From the Cattle header or farmer dashboard go to **My cattle → animal profile → Family tree**. The existing connected-records list should automatically drop the Planned badge when the GET route uses the real controller. Keep the profile breadcrumb and Back to profile links. Each linked node can open its own F6 profile, where the owner can continue exploring.

| Actor or record | Read tree and direct calves | Change parents |
| --- | --- | --- |
| Guest | Existing login redirect | Existing session protection |
| Farmer viewing own active animal | Yes | Yes |
| Farmer viewing own archived animal | Yes, labelled Archived | Restore the child through F6 before editing |
| Other farmer | 404 for tree and nested data | 404 |
| Signed-in non-farmer | Existing role restriction, no cattle data | Denied |
| Farmer + other roles | Same ownership rules | Same ownership rules |

Scope search, counts, linked node lookups and offspring to the same farm. For an invalid submitted parent ID, respond with a generic field error such as “Choose an available animal from your herd.” Never reveal whether the candidate belongs to somebody else.

## 6. Exact route contract

Both routes already exist in `routes/modules/cattle.php`. The supplied snapshot placed them outside the authenticated group. Inspect the current file, put both behind the existing session auth/role-policy setup, and retain URI, parameter and name.

| Method | URI | Route | Action |
| --- | --- | --- | --- |
| GET | /cattle/{cattle}/family-tree | cattle.family-tree | LineageController@show. Owner tree, direct calves and optional editor. |
| PUT | /cattle/{cattle}/parents | cattle.parents.update | LineageController@updateParents. Validate and atomically update the active child. |

Use the existing `{cattle}` binding. The edit link opens the same GET with `?edit=parents#parent-editor`. An HTML POST form with CSRF and `_method=PUT` submits the update. Reuse a current per-account write throttle. Success redirects to the named tree route with persistent feedback. A GET, search or pagination click never mutates records. Preserve F7 and F10 planned routes and their owners' controllers.

## 7. Parent slots and safe replacement

Each of the two slots has exactly one current representation.

| Slot state | Linked FK | Existing details column | Visible output |
| --- | --- | --- | --- |
| Linked | Same-owner cattle ID | NULL | Title and KB ID linking to profile, plus archive status |
| External | NULL | Nonblank text | “External reference” and exact escaped farmer text |
| Unknown | NULL | NULL or legacy blank | “Not recorded” |

On migration every current FK is null. Preserve all original text, including spelling and identifiers. Resolve legacy whitespace-only values as unknown for display. Never automatically match tags, nicknames or semen numbers, even if exactly one nearby animal appears to match.

Saving a link clears that slot's external text. Show the old text **before** saving and explicitly explain it will be replaced. Saving external clears the linked ID. “Clear this parent” clears both values, with the current parent's identity/reference visible. “Keep current” preserves that side verbatim. Neither unlinking nor clearing deletes an animal. F8 stores the current relationship. If historical corrections become a later requirement they need an explicit change log.

## 8. Frontend screens and content order

**F6 registration and profile.** Keep the two optional text inputs at registration with the hint “Know only a name, tag or semen reference? Enter it here. You can link a herd profile after saving.” After registration show the usual profile and a Family tree link. Profile mother/father rows display the three slot states in §7. Use the F6 photo controller and archive badge.

**F6 edit.** Show current parent information read-only plus **Manage parents**. Move parent mutation on existing cattle to the F8 editor. For existing clients/forms, an omitted field means preserve. If the old F6 update action must still accept external text, permit legacy edits only on unlinked slots, under the same transaction/version rules. Reposting an old textarea must never erase or override a linked parent. A stale F6 tab sees the usual 409. Adjust the F6 form and tests together, preserving ordinary edits.

**Tree page.** Breadcrumb → animal heading and stable ID → Edit parents for active child → Parents → Grandparents → Great-grandparents → Calves → Back to profile. Show relationship paths using human labels such as “Mother's father”, not unexplained node numbers. A person should be able to read the ancestry aloud. The focal animal is generation zero. On desktop arrange mother/father branches within each generation. At 360 px stack them in reading order. Use accessible HTML headings and lists. Make the whole relationship legible with styles and JavaScript disabled.

**Missing branches.** For a known linked node continue traversal. For an unknown/external slot show one terminal entry at that position (“Father · External reference · Semen S-12”). Omit the nonexistent deeper descendants of that branch from the ancestor view. This prevents an empty tree becoming fourteen blank cards. If both parents are unknown show those two slots and an invitation to record a parent. If one animal occurs via two different paths, display both occurrences with the same KB ID.

**Parent editor.** Identify the child at the top. Give Mother and Father separate fieldsets. Provide Keep current, Choose from my herd, Enter external details and Clear. In each slot show the saved value beside the proposed change. Identify each candidate by nickname/tag plus full KB ID, known age where available, and archive badge. Never rely on a photograph or name alone. A simple no-JS picker for a course-size herd may use owner-scoped, sex-filtered native selects. For a large herd use an exact KB ID field resolved within that herd as an alternative to fetching every row. If offering a bounded shortlist, the full-ID path must still reach every eligible animal. Display validation at the relevant slot and preserve choices after an error.

**Calves.** Show immediate recorded children, newest registration first with ID tie-breaker, 12 per page. Label the focal animal's role as mother or father on each row. Include archived calves with badges. “No linked calves” means no links in the user's records. Clicking a calf opens its private profile. Edits originate from the calf side, which keeps version and ownership unambiguous.

## 9. Input and integrity rules

| Input or rule | Server behavior |
| --- | --- |
| Expected version | Required positive integer from the child form. Check against the locked row. |
| mother/father action | Require both commands, each from keep, link, external or clear. A caller changing one sends keep for the other. |
| link | Accept exactly one selected local ID or canonical KB ID. Resolve to one owned cattle record, reject conflicting selectors. Ignore inactive browser controls safely or reject ambiguous payloads. Never accept a raw lookup against the global cattle table as authorization. |
| external | Require trimmed nonempty plain text ≤300 characters. Allow Bangla and literal semen IDs. |
| clear / keep | Accept no new value for that command. With JS disabled, explain only fields for the selected action apply. |
| Related identity | Child differs from both parents. The same record cannot occupy both slots. Validate the resulting pair even if one side was kept. |
| Sex | Mother female, father male. Unknown sex blocks a new link. Tell the owner to correct the candidate's F6 record if they know its sex. |
| Dates | When both exact, parent's birth_date must be strictly earlier than child's. Equal/later dates fail. Estimated or unknown dates allow the link with “Age order could not be verified.” |
| Reachability | The child must not appear anywhere above a proposed parent. This check covers recorded ancestry of every depth, including archived nodes. |
| Actor and fields | Owner, version increments and timestamps are assigned by the application. Profile ownership, sex, age, photos and archive state cannot be changed via F8. |

**Protect invariants after linking.** When F6 edits sex or an exact birth date, check the animal in both roles. A female linked as a mother cannot change to male/unknown while that link exists. A changed exact birthday must satisfy comparisons with both linked parents and all linked immediate children that have exact dates. Coordinate with F6's existing history-before-birth check. Offer a route to review conflicting records. A change from estimated to exact can reveal an impossible date, in which case reject the edit as a whole. Ordinary nickname changes need no graph traversal.

## 10. Design system, language and feedback

Reuse `<x-layouts.app>`, page-header, field/select/textarea, badge, alert, card, list-row, existing buttons and the cow-head icon. Use semantic tokens, the current fonts and the project's 48 px controls/44 px targets. The existing earth accent can identify cattle. Parent roles and archive/missing states require text. Optional thumbnails should use existing private small variants, with dimensions and lazy loading. Text alone suffices for the first three-generation screen.

Use existing English translation keys and `lang/bn.json`, with localized field errors. Draft key labels for review: **Family tree / বংশবৃক্ষ**, **Mother / মা**, **Father / বাবা**, **Recorded calves / নথিভুক্ত বাছুর**, **Not recorded / তথ্য দেওয়া হয়নি**. Preserve the actual KB ID and external identifiers when switching languages. Let long Bangla labels wrap. Keep source notes escaped. Place a linked error summary above the form and maintain visible focus and a normal return link on error/conflict. Verify the page in both themes and without JS.

## 11. MVC responsibilities

| Component | Contract |
| --- | --- |
| Cattle model | Explicit self-referencing mother() and father() belongsTo relations. Provide a direct calves query combining both FK columns under the mandatory owner predicate. Use current model helpers and private links. |
| LineageController | Authorize the focal animal, request the display/picker data, call the service, return Blade or redirect. |
| UpdateParentsRequest | Validate allowed commands/types, lengths, version and slot-specific inputs. Friendly translated errors. |
| CattlePolicy | Reuse owner view/update rules. Active state for modifying the focal animal. Apply on GET as well as PUT. |
| LineageService | Sole parent-link writer, ancestry traversal, direct calves query or query helper, and consistent lineage checks for relevant F6 profile edits. |
| Blade | Suggested `resources/views/cattle/family-tree.blade.php`, small generation and editor partials. Resolve links and labels from prepared data. No SQL or recursive relationship loading in views. |
| Tests | Feature tests under the repo's cattle area plus focused traversal tests. Run MySQL integration checks for writes and concurrent sessions. |

## 12. Database and deployment

Add an additive migration on existing `cattle` with nullable unsigned BIGINT `mother_id` and `father_id`, matching `cattle.id`. Both reference `cattle.id` with restricted hard deletion. Add indexes led by each FK for reverse lookup. Inspect generated indexes for duplicates. Keep the current owner FK, KB ID, legacy text, versions and timestamps. The migration changes no existing parent text, age, demo photo or profile version and requires no guessed backfill.

Same-owner, sex, chronology and cycle checks span rows and belong in the service transaction. The self-FKs enforce referenced record existence. Do not attempt an unverified MySQL CHECK involving the auto-increment id or incompatible FK actions. Validate migration SQL and constraints on MySQL 8.4. At deployment apply schema before enabling new writers. If the application release is reverted, preserve the populated link columns and check old writers for compatibility before re-enabling parent edits. Dropping the columns after people create links destroys data.

There is no parent-edge table, serialized tree, materialized path, duplicate calf list or stored grandparent. Those would repeat facts derivable from the two immediate links. Direct offspring query is logically `farmer_id = owner AND (mother_id = animal OR father_id = animal)`. Group the OR predicates so neither branch escapes the owner filter.

## 13. Atomic updates and preventing cycles

Write contract (proposed signatures, adapt to repository naming):

~~~text
updateParents(actor, calfId, motherCommand, fatherCommand, expectedCalfVersion)
    → saved calf and any age-uncertainty messages
ancestorsForOwner(ownerId, rootId, depth = 3) → path entries
calvesForOwner(ownerId, rootId, page) → paginated direct children
~~~

Use a **per-herd write lock**. For this project one farmer owns one herd, so the existing owner's users row provides a stable mutex without a new table. Every writer that changes a parent link or a linked animal's sex/exact chronology must participate. This deliberately serializes relatively infrequent pedigree edits by the same farmer. It leaves different farmers' herds independent.

1. Authenticate and perform basic policy/input checks. Start a transaction. Acquire the owner's users row with `lockForUpdate()` **first**, before performing graph reads or taking cattle locks. Reload the child under that owner, lock it and verify ownership, active state and version on the current row.
2. Resolve requested candidates in owner scope, including archived animals. Use a consistent ID order for additional row locks. Build the proposed pair with the two keep/link/external/clear commands. Validate age, sex, identity and exclusivity from current data.
3. Inside that serialization boundary, read current owner-scoped adjacency (id, mother_id, father_id only) and walk upwards from each proposed linked parent. Use an iterative stack, one active-path set for detecting a loop and a completed set for safely skipping already checked subtrees. Reaching the focal child rejects the link. Encountering a pre-existing loop or invalid referenced edge in the relevant path blocks an unverified write and yields a repair message. Repeated ancestors on separate valid branches are allowed. Clearing a corrupt edge must remain possible if the resulting reachable graph is sound.
4. **Never use the three-generation display limit for this write check.** At course scale a single skinny per-herd adjacency read plus linear-time traversal is easy to explain and test. If an operational traversal limit is later introduced, exhausting it must prevent the write, never declare it safe.
5. Save both slots atomically. Increment only the child's F6 version on a material change. Identical current-version commands may return “No changes.” On a stale submitted version return the project's 409 with a link to reload. A replay of an already committed stale form cannot apply a second increment. This PUT updates an existing resource, so it needs no create submission token.
6. Commit, then redirect to the tree. Errors leave both previous slots and version intact. The mother's and father's own versions do not change when their derived offspring lists change.

**Why a lock on just the calf fails.** With two female animals of unknown age, two tabs could concurrently make A the mother of B and B the mother of A. Both see an initially valid graph if they only lock different child rows. With the common owner lock, the second transaction checks the committed first edge and rejects the reverse link.

**Integration detail.** Ensure integrity reads see current committed data after obtaining the owner lock. Avoid inheriting an older MySQL repeatable-read snapshot from earlier plain reads in an outer transaction. Make the owner lock the first database operation of the coordinated transaction, or deliberately use current locking reads for all dependency data. F6 sex/DOB edits use the same owner-first order and re-read direct relatives before saving. A future F10 calving transaction must take this lock before locking cattle or creating/linking the calf. Pre-transaction validation alone cannot guarantee these rules.

## 14. Read algorithm and F9 data contract

For the tree GET load the authorized root. Expand one generation at a time. Collect non-null IDs from frontier slots, fetch distinct records in one owner-scoped query with archived rows included, and map them back to **each original path**. Heading and ordering are deterministic, mother before father within a path. Use the same reader for future F9. Accept a bounded integer depth (Sprint 2 supports 1–3) and expose the chosen depth in the result. Three complete generations have at most 14 ancestor positions plus the root.

Each returned position has a generation, path from root, side (first step), state, and linked cattle ID if available. The owner-facing presenter can add title, display ID, archive flag and external text. Keep the reusable identity result minimal. Use per-path visited IDs, initially containing the root. A repeated ID on the *same* path means corrupt data: emit an incomplete terminal position and stop that branch. Reaching the same ancestor by two distinct valid paths preserves both positions. Batch-fetching an ID once is compatible with displaying it twice.

| Example path | Generation | State | Identity | Meaning |
| --- | --- | --- | --- | --- |
| mother | 1 | linked | M | Focal calf's mother |
| mother → father | 2 | linked | G | Mother's sire |
| father → father | 2 | linked | G | Same G reached via another branch |
| mother → mother | 2 | external | null | External identity unverified, this branch ends |
| father → mother | 2 | unknown | null | No record for this slot |

For missing/deleted/inaccessible linked rows or a loop, expose a generic `unavailable` state with no foreign ID, name, handle or photo. Log a minimal diagnostic internally. A traversal stopped at the requested depth is a normal depth boundary, not an unknown parent. External and unknown branches are incomplete for F9. Future F9 can intersect linked IDs across two results, preserve generation/path evidence, and distinguish incomplete records. Its own route must separately authorize both roots and any disclosure to a shared agent. The F8 owner-facing view never grants that agent a family-tree session.

Measure query count separately for ancestry, authorized root, editor and paginated calves. Increasing visible nodes within a generation should not trigger per-card queries. Batch tree reads can use a consistent read snapshot if required for cross-generation consistency. Use a deterministic offspring order and PHP formatting helpers. Run EXPLAIN on reverse lookup if needed. Record measured results instead of assuming every OR condition uses both indexes.

## 15. Privacy and security review

Treat the tree, external semen references, family links and calf counts as private farm data. Authorize the root before resolving any related animal. Group the mother/father alternatives under the same owner predicate in the calves query. Reapply owner scope when expanding each generation, resolving a submitted KB ID and rendering validation feedback. Reuse F6 private photo delivery. Follow the existing private-response cache policy and avoid shared caches keyed only by cattle ID.

Allowlist writable fields, require CSRF on mutations and derive owner identity from the session. Render notes using Blade's escaped output. Bound the editor input and page size on the server. Log the operation and outcome using existing conventions without copying external references into logs. Review every path that writes the F6 details columns, including the old edit form. A normal profile save must preserve linked slots, and an older form must receive the usual version conflict. Avoid adding a second path that can bypass the lineage service.

## 16. Failure and recovery behavior

| Situation | Farmer sees | Persisted result |
| --- | --- | --- |
| One parent is invalid | Inline error naming the affected slot and a summary. Preserve the other proposed choice. | Neither slot changes. |
| Another tab updated the profile | Existing 409 page with a reload link. Show the latest saved values on reload. | The newer edit survives. |
| A referenced parent is archived | Archived badge and normal profile link. | Family links remain valid. |
| Tree contains an unreadable or cyclic edge | Localized “Record unavailable” on that branch. Healthy branches remain navigable. | The GET changes nothing. Avoid revealing a foreign animal's identity. |
| Save interrupted before commit | Retry or reload using the project's normal failure feedback. | Transaction rollback leaves the original pair intact. |
| Connection lost after pressing Save | Reload the tree to see the committed state before retrying. | A stale retry never applies the same change twice. |

## 17. Acceptance and regression tests

Use the designated MySQL test database and the actual web routes for policy, validation and persistence assertions. Use deliberately constructed fixtures for edge cases. The tests below define expected results. Record executions in §24.

| ID | Exercise | Observable pass condition |
| --- | --- | --- |
| A01 | Link an eligible recorded dam and sire in one submit. | Both names and KB IDs open the correct profiles. Child version increases once. Each parent lists the calf once. |
| A02 | Open pre-migration records with a semen reference, a name matching a local nickname, and blank text. | First two display as external, last as unknown. No guessed IDs or migration changes to source text. |
| A03 | Replace external with linked, replace linked with external, keep one slot verbatim, then clear one slot. | The preview explains replacements. Each submit saves exactly the requested slots. Previous parent loses the calf row after unlink. |
| A04 | Submit self, same animal in both slots, wrong or unknown sex, incompatible commands or oversized text. | Relevant field errors, no partial update or version bump. Exercise 300 and 301 characters using Bangla text. |
| A05 | Use exact parent DOB one day before, equal to and later than child DOB. Repeat with an estimated or missing date. | Earlier succeeds. Equal/later exact dates fail. Uncertain dates allow saving with uncertainty feedback. |
| A06 | Link an archived mother, read an archived focal animal, then submit an edit on that archived animal. | Archived mother remains navigable. Archived focal tree is readable and the write is rejected. |
| A07 | Try another farmer's tree and PUT, then submit another farmer's ID on one's own calf. | Foreign root returns 404 to either action. Parent field gives a generic error. Picker, counts, profile links, HTML and errors reveal no foreign data. |
| A08 | Exercise guest, buyer-only and farmer+buyer accounts. Submit without a CSRF token with middleware enabled. | Guest/role policies match §5. Dual-role farmer sees only own herd. CSRF failure leaves both slots intact. |
| A09 | Build a four-edge chain with unknown dates, then propose a link that closes the loop. | The write fails even when the focal calf lies beyond display depth. A separate unrelated valid parent still works. |
| A10 | Put the same known ancestor on two distinct paths; test a separate deliberately corrupt cyclic graph in an isolated fixture. | Both legitimate paths remain visible. Bad branch terminates predictably. No looping page or invented ancestors. |
| A11 | Show a root, three recorded ancestor generations, an external sire and a missing parent. | Correct maternal/paternal paths and termination states, no fourth generation, stable order. Use the same identity result in a small F9 contract test. |
| A12 | Submit the identical saved form twice. Open a stale F6 form, edit F8, then submit the F6 form. Repeat with F6 editing first. | One material change and one increment. Stale submissions return 409 and preserve newer data. Current-version no-op leaves version unchanged. |
| A13 | Run two overlapping writes on independent MySQL connections proposing opposite links for two same-owner animals with unknown ages. | Both cannot commit. After both finish, exactly one valid link remains when both requests were individually valid. Capture the final graph and outcomes. |
| A14 | Change a linked parent's sex or exact DOB, or a linked child's DOB, through F6. Race such an edit against creating the relevant F8 link. | No committed pair contradicts a parent role or exact chronology. Unrelated F6 edits work. No duplicate or detached links. |
| A15 | Force a persistence failure inside the transaction on the isolated test database. | Both slots and the version return to the prior values. Parent versions remain unchanged. |
| A16 | Give one animal more than one page of calves. Include archived calves and another owner's unrelated animals. | Stable pages with no duplicates or foreign results. Correct maternal/paternal label and archive badge for each calf. |
| A17 | Compare a sparse and filled third generation. Inspect query logging on fixture data and reverse-lookup EXPLAIN where executed. | Ancestry reads scale per generation. No per-node queries in Blade. Record query counts and dataset size. |
| A18 | Exercise the flow in Bangla and English with keyboard and JavaScript disabled. Render farmer text containing punctuation and markup as plain text. | Discoverable controls, translated errors, readable external text, and functional save, clear and navigation. |
| A19 | Run F6 create/edit/archive/photo policy coverage, F7 route smoke checks and existing F2 suite. Run demo seeding twice after manually changing a demo parent. | Existing finished features still behave as before. Demo rerun preserves farmer edits and creates no duplicate fixtures. |

A sequential stale-form test demonstrates version handling. A concurrency result requires overlapping transactions on separate connections to a shared committed fixture, with a controlled overlap and bounded wait. Verify database state after both requests complete. Report a concurrency check as pending if only sequential tests ran.

## 18. Human review and viva preparation

At 360 px, read a great-grandparent's entire path without horizontal scrolling. Navigate from the calf to a parent and find the calf again. Switch to Bangla, dark theme and keyboard-only input. Check focus after a validation error, a long external reference, and two cattle with the same nickname. Ask a teammate to distinguish “Not recorded” from “External reference” and to correct one parent without changing the other. Record what the teammate actually completed.

| Viva question | What to explain using the demo |
| --- | --- |
| Why are two self-referencing keys enough? | Each calf records up to two biological parents. The same rows also yield children by reverse lookup. |
| Why keep a semen reference? | It identifies what the farmer recorded. Without a linked herd record, it supplies no verifiable ancestor ID to F9. |
| Why are display and validation depths different? | A three-generation page is readable. A fourth-generation cycle still corrupts the graph. |
| What stops simultaneous valid-looking changes from creating a loop? | Demonstrate two edits on different child rows sharing a herd. Explain lock order, the second validation, and rollback. |
| How can a shared ancestor appear twice? | Two paths can reach the same animal. A loop repeats it along a single path. Show which paths the reader returned. |

## 19. Local demo data and sign-in

Use the project's existing local demo accounts and F6 cattle assets. The handoff lists the following logins with local demo password `password`. Verify them in the current checkout before publishing the walkthrough.

| Phone | Account | Purpose |
| --- | --- | --- |
| 01700000001 | Karim Mia · farmer | Main profile and pedigree walkthrough |
| 01700000002 | Salma Khatun · farmer/worker | Second owner for privacy checks |
| 01700000004 | Abdul Hamid · farmer | Independent herd |
| 01700000005 | Nasrin Akter · farmer/buyer | Farmer access with an initially empty herd |

After confirming the local development database, run the normal pending migrations. On a developer machine without demo fixtures, use the existing local-only commands.

~~~sh
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan kb:demo-cattle seed
~~~

Extend the existing demo cattle command. Its documented baseline is 12 cattle including one archived animal, with locally cached photos. First map existing fixtures by stable demo identity, farmer, sex and dates. Choose a calf, its mother, the mother's mother and her recorded father in Karim's herd for a three-generation chain. Give the focal calf an external sire reference such as “Demo semen batch S-018”. Give another animal unknown parents. Use a compatible archived animal in a linked branch where possible. Demonstrate a calf with two recorded parents on a second example or in the automated fixtures. If the current herd cannot represent the chain, add only the necessary named local fixtures and document the resulting count. Never alter real cattle, infer links from a nickname or mix owners to complete the demo.

Initialize links only for newly created demo fixtures, or once for existing demo fixtures using the project's supported seed bookkeeping. A cleared parent is a valid farmer edit. Null alone is insufficient to identify a never-seeded slot. If the command cannot safely distinguish these states, seed a fresh, distinctly identified local demo family once. Rerunning should keep IDs, links, manual clears, photos and existing accounts intact. Document actual display IDs, final counts, entry URL and any seeded archived animal in `docs/demo-assets.md`.

## 20. How Emon and a reviewer can test it

1. Start the app using the repository setup guide. Sign in as Karim using §19, open **My cattle**, and choose the focal animal by the display ID recorded by the implementation. Open **Family tree** from its F6 profile.
2. Trace mother → grandmother → great-grandfather. Read the external sire label. Open the grandmother's profile and return through her recorded calf. Open the unknown-parent example and compare the two terminal states.
3. On a separate editable demo animal, choose **Edit parents**, select an eligible dam and sire by KB ID and save. Open each parent and find the calf. Replace only the sire with an external reference. Confirm the dam is unchanged and the former sire no longer lists this calf.
4. Open the same child in two tabs. Save a change in the first and submit the older form in the second. Reload after the conflict and confirm the first edit survived. Clear one parent deliberately, run the local seed command again and verify the slot stays cleared.
5. Use Salma in a separate browser session. Open Karim's copied tree URL. Confirm the private record stays hidden. View Salma's own picker and confirm it contains only her eligible animals.
6. Repeat the essential save and navigation in Bangla at phone width with JS disabled. Confirm F6 still registers and edits a normal animal; smoke-test the already implemented F2 entry point on the running branch. Record the actual routes, accounts, fixture IDs and any checks you could not run.

## 21. Implementation order and shared files

1. Follow `AGENTS.md` and `docs/workflow.md`. Locate the existing F8 issue if available, inspect branch/worktree and check the actual staging baseline. Use Emon's approved `emon/` branch convention. Preserve uncommitted work and any F2 changes still under review.
2. Inspect routes, F6 model, binding, policies, forms, profile, seeders, migrations, lock/version behavior, image delivery and F7 changes. Send a short implementation map before editing. In a shared file, edit only the F8-owned route, link, translation keys, or rule. Coordinate cattle route and F6/F7 model changes with Sajedul through the documented workflow.
3. Build the additive migration and compatibility tests. Implement the two-slot transaction, then integrate the guarded F6 edits and test invariants. Implement the reader and private GET before styling its views. Finish with demo fixtures and cross-feature checks.
4. Likely shared touchpoints are `routes/modules/cattle.php`, the Cattle model and policy, F6 form/profile, `lang/bn.json`, existing English translations, `docs/IA.md` and `docs/demo-assets.md`. Change `public/css/app.css` only if existing components cannot express a usable layout. Link from existing cattle navigation; a shared dashboard edit is needed only if a real entry point is missing.
5. Update relevant architecture/SRS and AI disclosure according to repo practice. Populate §24 using actual outcomes, paths and decisions. After pulling updated staging, each teammate runs `php artisan migrate` against their own development DB. Test database setup follows the isolated MySQL test guide. Keep existing staging and development data intact.
6. Run focused tests and `composer check`. The handoff's 468 passing tests preceded this feature. Report the count actually observed on the implementation branch. Prepare a reviewable PR for staging and follow the student-confirmation rule for merging.

## 22. Copy-ready prompt for Claude Code

Place this file at `docs/features/F8-parentage-and-family-tree.md`, then send the following prompt with repository access.

~~~text
I am Emon (branch prefix emon/). I have implemented F2. My task now is Sprint 2 F8 / R8, Parentage and Family Tree Tracking, in Krishi Bondhu. Implement F8 in the existing repository using docs/features/F8-parentage-and-family-tree.md. This is a proposal to reconcile with the current checkout. Keep my F2 work and teammates' changes safe, including any work that has not yet reached staging.

Read AGENTS.md, CONTRIBUTING.md, docs/workflow.md, docs/project-context.md, docs/architecture.md, docs/design-system.md, docs/IA.md, docs/srs.md, docs/first-time-setup.md, docs/third-party.md, docs/ai-usage.md and docs/demo-assets.md as present. Read F6's spec and implementation record, this F8 spec, and the latest cattle/F7 changes. Inspect composer.lock, actual routes and route binding, roles/policies, Cattle, migrations, the F6 forms/controllers, versioning, demo seed command, shared components, translations, theme and tests. Check the current worktree and team issue/branch workflow. Follow the repo's rules for coordinating shared-file work. Do not invent an issue number or assume F2 is merged.

Before editing, report a concise implementation map of current contracts, affected files, shared changes, proposed decisions and material conflicts. Then continue with ordinary reversible F8 decisions. Ask only if a real approval, dependency or conflicting shared contract needs my decision. Keep Laravel MVC, Blade, MySQL, plain JS and the custom design system. Implement the graph rules yourself. Preserve unrelated work, shared migrations, current data and private photos.

Implement the two existing named F8 routes behind the established auth, farmer and owner checks. Use the calf's family-tree page for editing. Add safe nullable indexed self-FKs with restricted hard deletion. Preserve existing F6 external details without guessing links. Support keep, link, external and clear per slot with explicit replacement feedback, accurate archived/unknown states and bilingual no-JS forms. Reconcile F6 fields so ordinary edits cannot erase or bypass valid links. Include parent nodes linked to private profiles and paginated direct calves.

Use the §13 transaction and shared lock ordering. Re-read current data under the lock, check the calf's F6 version, validate same herd, distinct animals, sex, exact DOB and full-depth cycle freedom. Guard relevant F6 sex and date edits under the same lock. Commit both slots atomically, increment the calf version once on a change and keep parent versions stable. Handle stale requests and interrupted saves. Keep authorized traversal batched to three visible generations, preserving each path and distinguishing missing, external and unavailable data. Expose the minimal internal reader for later F9 and parent update method for F10. F7, F9 warnings, F10 calving and agent herd access belong to their feature owners.

Extend the existing local demo cattle flow per §19. Reuse suitable owned fixtures, demo accounts and cached images. Seed a usable three-generation pedigree, an external sire, and an unknown branch. Preserve edits including deliberately cleared parents across reruns. Verify local sign-in credentials and record actual display IDs and click paths. Keep demo data development-only.

Run the §17 acceptance checks on the designated MySQL test DB, focused F6 regressions, existing F2 checks and composer check. Use separate concurrent connections for the graph races. Check ownership, cycle beyond display depth, repeated ancestor on valid paths, preservation of legacy text, stale 409s, archived cattle, query behavior, mobile, keyboard, no JS, themes and Bangla. Independently review the final diff against the SRS and these acceptance criteria. Record exactly which checks ran, what passed, what failed or remains unverified, and any deviations. Never claim browser, concurrency, translation review or performance evidence from code inspection alone.

Update the appropriate living docs, AI disclosure and §24 implementation record. Finish with a Start here guide for me: migration and local seed commands, actual URL, demo farmer login, focal KB ID, click-through, the files and routes changed, test results, remaining risks, viva explanation and reviewable PR description for staging. Use the team's branch and PR workflow and student confirmation before an agent-performed merge. Leave release to the team. Do not deploy, force-push, reset shared history or rebuild the development database.
~~~

## 23. References and evidence

- Group 8 approved feature document and SRS §4 R8 establish the farmer, parent-link and multi-generation tree requirements. The revised CSE470 project outline and faculty announcement govern framework and MVC choices.
- Emon's 3 December handoff, `context(1).md` §§6–9, supplies F6 behavior, route names, demo accounts, integration questions and the test gaps from earlier features. The team's remaining-features sprint plan supplies feature ownership and sequencing.
- Reconcile the current branch with the F6 implementation record, route map, database migrations, project design system, AI disclosure policy and demo documentation when implementing. These are the sources for exact file paths, current commands and component APIs.
- For owner policies and transaction semantics, see [Laravel authorization](https://laravel.com/docs/13.x/authorization) and [MySQL 8.4 InnoDB locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html).
- For semantic heading and list structure in the server-rendered tree, see [W3C WAI page structure](https://www.w3.org/WAI/tutorials/page-structure/).

## 24. Implementation record

Built by Emon with Claude Code on 3 December 2026, branch `emon/f8-parentage-and-family-tree`, issue #51 (see `docs/ai-usage.md`). This section records what was actually built and checked. Where it differs from the proposals above, this section wins.

### 24.1 What was built

| Area | Files |
| --- | --- |
| Schema (§12) | Migration `2026_12_03_200000_add_parent_links_to_cattle`: nullable `mother_id` / `father_id` → `cattle.id`, `restrictOnDelete`, one index each (created by the foreign keys; no duplicates). Existing parent text untouched |
| Rules and reads (§9, §13, §14) | `App\Services\LineageService`: `updateParents()` (the only link writer), `assertProfileChangeKeepsLinks()` (F6 guard), `ancestors()` (the F9 reader), `parentsOf()`, `calvesOf()`, `candidatesFor()`, `lockHerd()`, `pathLabel()` |
| Model | `Cattle::mother()`, `father()`, `scopeInHerdOf()`, `parentState()`, `externalParentText()` |
| Pages (§6, §8) | `LineageController`, `UpdateParentsRequest`, `resources/views/cattle/family-tree.blade.php`, `_lineage-node`, `_parent-editor`, `_parents` (profile and edit page), styles in `public/css/cattle.css` |
| F6 integration (§8, §9) | `CattleService::update()` takes the herd lock first and calls the guard; `UpdateCattleRequest::profileData()` never writes parent text; the F6 edit form shows parents read-only with **Manage parents** |
| Demo (§19) | `kb:demo-cattle`: new fixture A-07 Sultan and the `lineage` plan in `database/seeders/data/cattle-demo-fixtures.php`, applied once |

Routes: `cattle.family-tree` and `cattle.parents.update`, same URIs and names, moved inside `auth`; the PUT uses F6's `throttle:30,1,cattle-change`. No route was added or removed.

### 24.2 Decisions and deviations

| Spec | Built | Why |
| --- | --- | --- |
| §8 F6 edit "permit legacy edits only on unlinked slots" | The F6 edit form no longer writes parent text at all (registration still does). Parents of an existing animal change only on the family tree page | One writer for parents; an old form can never erase or override a link |
| §13 lock order | Owner's `users` row `FOR UPDATE` first, then the calf, then the chosen parent (locking read); the loop check reads the herd's `id, mother_id, father_id` with a shared lock | Locking reads always see the newest committed rows, so no older snapshot is used |
| §9 "unknown sex blocks a new link" | Applied to new links only; a kept link is not re-checked for sex (the F6 guard prevents the sex from changing while it is linked) | A keep never changes anything |
| §8 large-herd picker | Native select of the herd's animals of the right sex (archived included, active first) plus a KB ID field | Course-size herds; the KB ID field reaches every animal |
| §19 demo | Added one fixture, A-07 Sultan (reuses Raja's cached photo). Bulbuli is archived, so the command restores her, links her father and archives her again | Karim's herd had no bull old enough for a three-generation chain |
| §16 unreadable branch | Shown as "Record unavailable"; nothing is logged | No logging convention exists in the project yet |
| `Family tree` in Bangla | Kept F6's existing translation "বংশতালিকা" (spec draft: বংশবৃক্ষ) | One term across the app; change both together if the team prefers |

### 24.3 Evidence (what actually ran)

- **Automated:** 23 new tests in `tests/Feature/Lineage/` plus 1 new and 2 updated tests in `tests/Feature/Cattle/`, on the MySQL 8.4 test database. They cover A01–A12, A14–A18 and A19 (the demo-seeding part). `composer check` passes with **571 tests** (545 before F8).
- **Concurrency (A13, A14):** `LineageConcurrencyTest` uses two real database connections and committed data. A second connection holds the herd lock with an uncommitted link. The app's write (a reverse link for A13, a sex change for A14) waits and times out. After the second connection commits, the app's retry re-reads and is refused. Final graphs: exactly one link, and the mother still female. This is lock evidence from two connections in one PHP process, not from two separate web requests.
- **Migration:** applied, rolled back and applied again on the local development database with existing cattle. Indexes checked: `cattle_mother_id_foreign` and `cattle_father_id_foreign`, no duplicates.
- **Query counts (A17):** the reader used 1 query for a tree with only parents and 3 queries for a full tree of 14 ancestors (fixture data). `EXPLAIN` was not run.
- **Manual smoke run** with `curl` against `php artisan serve` and the seeded development database (no JavaScript, 3 December 2026):
  - Chhoto's tree showed Moni, the external semen reference, Bulbuli (Archived) and Sultan twice. Moni's tree listed Chhoto as a calf.
  - Linking T-05's mother to Bulbuli by KB ID saved, showed the "age order could not be verified" note, and Bulbuli then listed T-05. The old form then got 409, and clearing the link worked.
  - Linking Chhoto as Moni's mother was refused (exact birth order), and Moni was unchanged.
  - Salma got 404 for Karim's tree and profile.
  - The tree rendered in Bangla.
- **Not run, so not claimed:**
  - a real browser check (360 px, dark theme, keyboard, focus after errors);
  - two simultaneous web requests (the lock was tested on two connections from one process);
  - `EXPLAIN` on the calves query;
  - the teammate usability check in §18;
  - review of the Bangla text by a fluent reader.

### 24.4 Setup for teammates

- `php artisan migrate` (adds `mother_id` and `father_id` to `cattle`).
- Demo (development only, **delete before release**): `php artisan kb:demo-cattle seed` (or `php artisan db:seed --class=DemoSeeder`). Log in as Karim 01700000001 / `password`. The command prints Chhoto's family tree URL. See `docs/demo-assets.md` → "F8 demo family".

### 24.5 Later changes by other features

- **F9** (Sprint 4): `BreedingCheckService` reads two families with `LineageService::ancestors()` (depth 3) and compares
  them by linked id; its recording contract takes `lockHerd()` first, so a parent change and a recording take turns.
  The demo command applies F9's bull link (`breeding` in the fixtures) once, under its own manifest flag.
