# Independent previews and live releases

## Everyday use

Production polling is enabled. Preview provisioning is pending. Once the preview host is online,
merge current staging into your branch so it includes the branch CI workflow, then push as yourself.
Use your own prefix. The latest push in that prefix wins across branches. After CI passes, allow
about six minutes for polling plus build time. Sign in with your individual HTTP credentials, then
use a disposable app account. Each slot keeps its own uploads and MySQL data across branch switches.
Do not use personal data, live API keys or production credentials. There is no demo seed by default.

| GitHub login | Branch | Preview hostname (replace IP with the dashed preview IP) |
| --- | --- | --- |
| imoooooooon | emon/* | emon.IP.sslip.io |
| jarifff | jarif/* | jarif.IP.sslip.io |
| mugdhoo44 | mehrab/* | mehrab.IP.sslip.io |
| sajedulislam5840 | sajedul/* | sajedul.IP.sslip.io |

Keep the normal working branch → staging → main release process. A successful push run of CI
on main is eligible for production. No teammate needs a copy of the AWS key to trigger it.
Green CI alone does not confirm deployment. Check the site, confirm the live SHA with the
operator and report the release to the group. No automatic chat notifications are configured.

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
Changes under database/migrations pause deployment. Review every change for data loss and
compatibility with the previous app. Stop and consult the team if destructive. For a reviewed,
backward-compatible change, write the exact 40-character main SHA to ~/kb-release/reviewed.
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

## One-time preview server setup

Use a separate Ubuntu host with user ubuntu, passwordless sudo, Docker Engine and Compose v2
with --wait support, Git, jq, OpenSSL, curl and flock. Plan for four MySQL 8.4 instances and
concurrent builds. Start with 8 GiB RAM and monitor capacity. Use a stable public IPv4 address.
Allow inbound TCP 80 and 443 and restrict SSH to administrators. Block container access to cloud
metadata and production networks. Attach no cloud credentials. Only trusted team code belongs here.

From a reviewed checkout on that host, outside ~/krishibondhu, run the following once, replacing
the example IP. The installer creates ~/kb-release and refuses to overwrite an existing installation.

```bash
bash ops/install-previews.sh 203.0.113.10
sudo systemctl list-timers 'kb-release@*'
sudo journalctl -u kb-release@jarif.service -n 50
sudo docker logs kb-proxy
```

Share each username and its ~/kb-release/USERNAME/password privately with the owner.
Verify DNS, HTTPS, a 401 without credentials, login, /up and a branch update for each slot.
Caddy uses public sslip.io DNS and ACME. DNS filters or certificate issuance limits may delay setup.
If a preview migration fails, inspect the logs and fix forward. A branch switch does not undo prior
migrations. Review disk space and remove unused build cache as needed. Recreating a slot's database
deletes its data and requires the owner's agreement.

Both hosts use public GitHub access and require no GitHub deployment secrets. API outages,
rate limits, a renamed repository, a replaced workflow or a private repository can stop polling.
Run bash ops/test-release.sh for local selection and simulated failure checks.
