# Deploy to the shared live website

Anyone on the team can release to [the live website](https://3.27.71.206/) through GitHub.
Test locally, merge your PR into staging, then coordinate the release of all staged work
with the team as described in [the workflow](workflow.md#9-end-of-sprint-friday-and-release-to-main).
Once the release PR is merged into main and push CI passes, allow about six minutes for
polling plus build time. Changes to migrations must be approved in the release PR (below).
Green CI alone does not confirm deployment. Check the site, confirm the live SHA with the
operator and report the release to the group. No automatic chat notifications are configured.

## Approve database changes in the release PR

If the release adds or changes files in `database/migrations`, the site is not updated until someone approves them.
Anyone on the team can:

1. Review every migration that is not live yet, including any from an earlier release that is still waiting. Check
   for data loss and that the previous app still works with the new tables. If one is destructive, stop and ask the team.
2. Add this line on its own to the description of the `staging` to `main` PR, with the full SHA of the latest
   `staging` commit in that PR (`gh pr view <number> --json headRefOid`):

   ```text
   Migrations reviewed: <40-character SHA>
   ```

If `staging` gets another commit before the merge, the approval no longer counts: review again and update the SHA.
The line can also be added after the merge. The watcher reads it on its next check.

## Production operator

The Ubuntu host polls GitHub's public CI workflow 415958921 every six minutes via systemd.
The installed script is separate from the web app. Review and manually reinstall script changes.
The initial baseline on 18 December 2026 was 3a4919e. Live source differed in AGENTS.md and
docs/project-context.md. The watcher did not replace the running app on installation.

```bash
sudo systemctl list-timers kb-release@production.timer
sudo journalctl -u kb-release@production.service -n 50
cat ~/kb-release/live
bash ~/kb-release/bin/release.sh check
```

The watcher checks the latest main push, remote branch tip, live health and free disk space.
Changes under database/migrations pause deployment until the release PR approves them (above). If GitHub's
answer cannot be used, an operator can approve a reviewed, backward-compatible change by writing the exact
40-character main SHA to ~/kb-release/reviewed.
The next run backs up source and MySQL under ~/backups, builds with the existing server Dockerfile,
checks main again, replaces only the app, runs migrations and requires HTTPS /up to return 200.
Monitor disk usage and arrange backup retention. Uploads stay on their existing volume.

If a backup, build or rollout fails, alert the team and inspect the journal and ~/kb-release/hold.
The watcher attempts to restore the previous source and image on startup, migration or health failure.
It never restores the database automatically. Check the DB and site before clearing the hold.
If interrupted during the source swap, inspect the timestamped backup and the previous image
krishibondhu-app:previous before restarting. Do not overwrite newer user data.
For manual deployments, disable the timer first and wait for the service to finish. After a verified
manual release, record its exact SHA in ~/kb-release/live and re-enable the timer.

```bash
sudo systemctl disable --now kb-release@production.timer
sudo systemctl status kb-release@production.service
# After recovery and verification only
sudo systemctl enable --now kb-release@production.timer
```

The watcher uses public GitHub access without deployment secrets. API outages, rate limits,
a renamed repository, a replaced workflow or a private repository can stop polling.
Run bash ops/test-release.sh for local selection and simulated failure checks.
