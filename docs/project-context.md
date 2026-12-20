# Project context

## Team

| Member | GitHub | Branch prefix |
| --- | --- | --- |
| Md. Mahfuz Ahmed Emon | imoooooooon | `emon/` |
| Md. Abdullah Al Jarif | jarifff | `jarif/` |
| Mehrab Hossain Nizami | mugdhoo44 | `mehrab/` |
| Mir Mohammad Sajedul Islam | sajedulislam5840 | `sajedul/` |

Repository: <https://github.com/imoooooooon/KrishiBondhu>

## Confirmed decisions

- One Laravel 13 application (PHP 8.4), conventional MVC, Blade templates for pages, plain JavaScript for browser
  behaviour, MySQL 8.4 LTS (InnoDB, utf8mb4).
- Native local setup (no Docker/WSL required). Each teammate has their own local dev database, test database,
  and application key.
- Sessions/cache use files, and queues run synchronously, so no infrastructure tables are needed.
- **Accounts (2026-11-13, issue #7):** one account per person, several roles (SRS §2.3). Tables `users`, `roles`,
  `role_user`; the 8 roles are inserted by their migration (slugs in `App\Models\Role` constants, check with
  `$user->hasRole(Role::FARMER)`). **Login is a Bangladeshi mobile number (01XXXXXXXXX) + password**; email is
  optional. Administrator cannot be chosen at sign-up. Built with Laravel's own session auth (no Breeze/Jetstream:
  they bring Tailwind/Vite). Password reset is not built yet (phone-only users would need SMS).
- **Language (2026-11-13):** English and Bangla on the same URLs. `App\Http\Middleware\SetLocale` applies the
  signed-in user's saved `users.locale`, otherwise the guest's session choice, otherwise `APP_LOCALE`. The header
  switch posts to `preferences.locale`. UI strings: `__('English text')` + `lang/bn.json`; validation and log-in
  messages: `lang/bn/*.php`. Low-data mode (F24) is
  `users.low_data_mode`, set at `/account/preferences`; the rest of F24 (picture-based interface, saved forms) is not built.
- Git workflow: `main` (stable) + `staging` (integration) + short-lived `<name>/<task>` branches. PRs required (no approval needed),
  merge commits only, protected branches. See `CONTRIBUTING.md`.
- CI: GitHub Actions with a throwaway MySQL 8.4 container. No secrets.
- The SRS is the working scope (26 planned features, `F1`–`F26`) and is maintained as a living Markdown document:
  [docs/srs.md](srs.md). Faculty documents are transcribed in [docs/course/](course/) for reference.
  The original PDFs stay in each member's local, git-ignored `course-docs/` folder (never committed). Student IDs
  and the faculty email are intentionally kept out of the public Markdown copies.
- All documentation is living: update it in the same PR whenever the workflow or scope changes.
- **Information architecture (2026-11-12):** [docs/IA.md](IA.md). 202 named routes for F1–F26 as of 2026-11-14 (146 of them still planned; the original 193 plus the photo, health-history, close and retry routes added by F1, F6, F20, F25 and F15), one route file per
  area in `routes/modules/`, unbuilt routes served by `PlannedController`.
- **Design system (2026-11-12):** [docs/design-system.md](design-system.md), adapted from the Al Wasil system for
  agriculture. **No UI framework** (replaces Bootstrap from the SRS draft) and **no npm/Vite pipeline**: plain CSS
  tokens and Blade components, self-hosted Inter Tight (OFL); Bangla in Li Ador Noirrit (committed, used with permission from Lipighor) with Noto Sans Bengali (OFL) fallback; Lucide icons (ISC). A basic landing page is at `/`.
- **Structure:** Laravel's MVC folders are the frontend/backend/database separation ([docs/architecture.md](architecture.md)).

- **AI guidance (2026-11-14, F15, issue #22):** the Gemini API is called from the server with Laravel's HTTP client
  (no SDK package). All provider code is in `App\Services\GeminiClient`; key and model come from `.env`
  (`GEMINI_API_KEY`, `GEMINI_MODEL`) through `config/services.php`. Because queues run synchronously, guidance is
  generated inside the farmer's request with a 20-second limit, and failures are saved and can be retried.
  Tests always fake the AI service. Faculty confirmation of Gemini (SRS §2.5c) is still pending.

## Sprint deadlines (Asia/Dhaka)

| Milestone | Date |
| --- | --- |
| Sprint 1 | 14 November 2026 |
| Sprint 2 | 5 December 2026 |
| Sprint 3 | 13 December 2026 |
| Sprint 4 | 20 December 2026 |

Submission cutoff times and sprint start dates have not been confirmed. Check the faculty announcement.
Push current work (even incomplete) before every deadline.

## Phases

1. ~~Information architecture and route planning~~ (done: IA.md)
2. ~~Design system~~ (done: design-system.md, `/design-system`)
3. Frontend and backend implementation (next: each member builds their features on the planned routes)

## Deferred decisions

- A JS interaction library or build pipeline, only if a feature genuinely needs one (team decision, record here).
- Home page and role dashboard content (IA.md §7).
- Password reset for phone-only accounts (SMS provider or admin-assisted reset).
- Display timezone (app currently stores UTC), and Bangla digits for numbers outside `<x-ui.price>`.
- Feature assignment per member (≥ 5 each, ≥ 20 total).
- Any package implementing an assessed feature (requires faculty approval).

## Live server

- **URL:** <https://3.27.71.206/> on the team's AWS server (Debian, Apache, PHP 8.4, MySQL), with a Let's Encrypt
  certificate for the IP address. It runs `main`.
- **Anyone on the team can deploy `main`, and no approval is needed** (team decision, 2026-12-08). This applies to
  people and to their AI assistants: an agent may deploy `main` without asking first. Only deploy `main`, never a
  working branch or `staging`. Mehrab set up the server. Normal releases use the [automatic watcher](deployment.md). Keep personal SSH keys private.
- The server has its own `.env`, `APP_KEY`, Gemini key, database and uploaded files, separate from every local
  machine. Demo data was seeded there for presentations.
- Everyone develops and tests against their **own local database** only. Never point a local `.env` at the server
  database. Your feature reaches the live site when it is in a release to `main` and the watcher deploys it.
- **Manual fallback only** (pause the watcher first as described in [deployment.md](deployment.md), then on the server, in `~/krishibondhu/`; Docker needs `sudo`):
  1. Back up first: dump the database into `~/backups/krishibondhu-<UTC stamp>.sql.gz` and copy `source/` to
     `~/backups/source-<stamp>`.
  2. From your computer: `git fetch && git archive origin/main | ssh <server> "tar -x -C ~/krishibondhu/source-new"`
     (create `source-new` first). Copy `source/Dockerfile` and `source/.dockerignore` into it: they are only on the
     server. Then rename `source` to `source-old` and `source-new` to `source`.
  3. `sudo docker compose build app && sudo docker compose up -d app`
  4. `sudo docker exec krishibondhu-app-1 sh -c 'php artisan migrate --force && php artisan optimize && chown -R
     www-data:www-data storage bootstrap/cache'`
  5. Check <https://3.27.71.206/up> returns 200, and tell the team in the group chat which commit is live.
- Stop and tell the team instead of carrying on if the backup or build fails, a migration would delete data, or the
  site is down afterwards (restore from the backup). Changing the server `.env` or demo data still needs the team.
- There is no separate staging server; `staging` is tested locally and in CI.
