#!/usr/bin/env bash
# Installed separately from application code. Only the fixed GitHub repository is trusted.
set -euo pipefail
umask 077
repo=imoooooooon/KrishiBondhu
remote=https://github.com/$repo.git
api=https://api.github.com/repos/$repo/actions/workflows/415958921/runs
commits=https://api.github.com/repos/$repo/commits
root=$HOME/krishibondhu
state=$HOME/kb-release
branch=main

select_run() {
    jq -r --arg repo "$repo" '
        [.workflow_runs[] | select(.event == "push" and
            .head_repository.full_name == $repo and .head_branch == "main")]
        | max_by(.run_number) | select(.status == "completed" and .conclusion == "success")
        | .head_sha'
}

health() {
    local code
    for delay in 1 2 3 5 8 10; do
        code=$(curl -sS --max-time 8 -o /dev/null -w '%{http_code}' "$1/up") || code=0
        if [[ $code == 200 ]]; then return 0; fi
        sleep "$delay"
    done
    return 1
}

tip() {
    git check-ref-format "refs/heads/$branch"
    local current
    current=$(git ls-remote --exit-code "$remote" "refs/heads/$branch" | cut -f1)
    [[ $current == "$sha" ]]
}

checkout() {
    git init -q --bare "$tmp/git"
    git --git-dir="$tmp/git" fetch -q --depth=1 "$remote" "refs/heads/$branch"
    [[ $(git --git-dir="$tmp/git" rev-parse FETCH_HEAD) == "$sha" ]]
    mkdir "$tmp/source"
    git --git-dir="$tmp/git" archive "$sha" | (umask 022; tar -x -C "$tmp/source")
    # Keep host configuration and build inputs outside branch control.
    [[ ! -e $tmp/source/.env && ! -L $tmp/source/.env ]]
    [[ ! -e $tmp/source/Dockerfile && ! -L $tmp/source/Dockerfile ]]
    [[ ! -e $tmp/source/.dockerignore && ! -L $tmp/source/.dockerignore ]]
}

release_pulls() { curl -fsS --max-time 25 "$commits/$sha/pulls"; }

# Approved when the merged staging -> main release PR has this line in its description, with the PR's own
# final commit: "Migrations reviewed: <40-character staging SHA>". A commit added after the review changes
# that SHA, so an old approval never covers new work. Anything missing or unreadable means not approved.
migrations_approved() {
    if [[ $(cat "$state/reviewed" 2>/dev/null || true) == "$sha" ]]; then return 0; fi
    release_pulls | jq -e --arg repo "$repo" --arg sha "$sha" '
        any(.[]; .merged_at != null and .merge_commit_sha == $sha and
            .base.ref == "main" and .head.ref == "staging" and .head.repo.full_name == $repo and
            (.author_association | IN("OWNER", "MEMBER", "COLLABORATOR")) and
            (("Migrations reviewed: " + .head.sha) as $line |
                (.body // "") | split("\n") | any(.[]; sub("\\s+$"; "") == $line)))' >/dev/null
}

compose() { sudo -n docker compose -f "$root/compose.yaml" "$@"; }

production() {
    cd "$root"
    local url=https://3.27.71.206
    health "$url"
    if [[ $mode == check ]]; then
        compose exec -T app php artisan migrate:status --no-ansi
        compose exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction --no-tablespaces --set-gtid-purged=OFF -u"$MYSQL_USER" "$MYSQL_DATABASE" >/dev/null'
        echo "Dry run OK for $sha (no deployment)"
        return
    fi
    [[ -s $state/live && ! -e $state/hold ]]
    if [[ $(cat "$state/live") == "$sha" ]]; then return; fi
    [[ $(df -Pk . | awk 'END {print $4}') -gt 3145728 ]]
    checkout
    if ! diff -qr source/database/migrations "$tmp/source/database/migrations"; then
        if ! migrations_approved; then
            echo "Migration review required for $sha" >&2
            exit 1
        fi
    fi
    cp source/Dockerfile source/.dockerignore "$tmp/source/"
    backup=$HOME/backups/krishibondhu-$(date -u +%Y%m%dT%H%M%SZ)
    mkdir -p "$backup"
    printf '%s\n' "$sha" > "$state/hold"
    tar -czf "$backup/source.tar.gz" source
    tar -tzf "$backup/source.tar.gz" >/dev/null
    compose exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction --no-tablespaces --set-gtid-purged=OFF -u"$MYSQL_USER" "$MYSQL_DATABASE"' | gzip > "$backup/db.sql.gz"
    gzip -t "$backup/db.sql.gz"
    gzip -dc "$backup/db.sql.gz" | tail -1 | grep -q '^-- Dump completed'
    old=$(sudo -n docker inspect -f '{{.Image}}' "$(compose ps -q app)")
    sudo -n docker tag "$old" krishibondhu-app:previous
    sudo -n docker build -t krishibondhu-app:candidate "$tmp/source"
    tip
    mv source "$backup/source"
    mv "$tmp/source" source
    sudo -n docker tag krishibondhu-app:candidate krishibondhu-app:latest
    if compose up -d --no-build --no-deps --force-recreate app &&
        compose exec -T app sh -ec 'php artisan migrate --force && chown -R www-data:www-data storage bootstrap/cache' &&
        health "$url"; then
        echo "$sha" > "$state/live.new"
        mv "$state/live.new" "$state/live"
        rm -f "$state/hold" "$state/reviewed"
        echo "Live $sha"
    else
        echo "Release failed. Restoring app only. Inspect database and $backup before resuming." >&2
        mv source "$backup/failed"
        mv "$backup/source" source
        sudo -n docker tag "$old" krishibondhu-app:latest
        compose up -d --no-build --no-deps --force-recreate app
        health "$url"
        exit 1
    fi
}

main() {
    mode=${1:-check}
    [[ $mode == check || $mode == production ]] || exit 2
    if [[ $mode == production ]]; then
        exec 9>"$state/main.lock"
        flock -n 9 || exit 0
    fi
    sha=$(curl -fsS --max-time 25 "$api?event=push&branch=main&per_page=1" | select_run)
    if [[ ! $sha =~ ^[0-9a-f]{40}$ ]]; then echo "No eligible green push for main"; exit 1; fi
    tip
    if [[ $mode == check ]]; then production; return; fi
    tmp=$(mktemp -d "$state/work.XXXXXXXX")
    trap 'rm -rf -- "$tmp"' EXIT
    production
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then main "$@"; fi
