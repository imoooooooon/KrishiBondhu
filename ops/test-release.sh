#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/release.sh"
fixture() {
    jq -n --arg branch "$1" --arg event "$2" --arg result "$3" '
        {workflow_runs: [{head_repository:{full_name:"imoooooooon/KrishiBondhu"},
        head_branch:$branch,event:$event,run_number:22,
        status:"completed",conclusion:$result,head_sha:"new"}]}'
}
expect() {
    local actual
    actual=$(select_run)
    [[ $actual == "$1" ]] || { echo "Expected [$1], got [$actual]"; exit 1; }
}
fixture main push success | expect new
fixture main pull_request success | expect ''
fixture staging push success | expect ''
fixture main push success | jq '.workflow_runs[0].head_repository.full_name="fork/KrishiBondhu"' | expect ''
fixture jarif/topic push success | expect ''
fixture main push failure | jq '.workflow_runs += [.workflow_runs[0] + {run_number:21,conclusion:"success"}]' | expect ''
echo 'Release selection checks passed'

# Run the production control flow against disposable files and fake external commands.
sandbox=$(mktemp -d)
trap 'rm -rf -- "$sandbox"' EXIT
export HOME=$sandbox
root=$HOME/krishibondhu
state=$HOME/kb-release
tmp=$state/work
mkdir -p "$root/source/database/migrations" "$tmp"
touch "$root/source/Dockerfile" "$root/source/.dockerignore"
echo old > "$root/source/version"
echo old > "$state/live"
sha=new
mode=production
health() { [[ ! -e $root/unhealthy ]]; }
tip() { return 0; }
checkout() {
    mkdir -p "$tmp/source/database/migrations"
    echo new > "$tmp/source/version"
    touch "$tmp/source/database/migrations/add.php"
}
sudo() {
    if [[ $* == *'docker inspect'* ]]; then echo old-image; fi
    if [[ $* == *'docker build'* && -e $root/build-fail ]]; then return 1; fi
    return 0
}
compose() {
    case "$*" in
        'exec -T db '*) echo '-- Dump completed on test' ;;
        'up '*) if [[ $(cat source/version) == new ]]; then touch unhealthy; else rm -f unhealthy; fi ;;
    esac
    return 0
}
# The GitHub answer for the release PR: merged from staging, with the review line for its final commit.
approved_pull() {
    jq -n '[{merged_at:"2026-12-19T00:00:00Z",merge_commit_sha:"new",author_association:"COLLABORATOR",
        base:{ref:"main"},head:{ref:"staging",sha:"abc",repo:{full_name:"imoooooooon/KrishiBondhu"}},
        body:"Release\r\n\r\nMigrations reviewed: abc\r\n"}]'
}
release_pulls() { echo '[]'; }
expect_approval() {
    local actual=no
    if migrations_approved 2>/dev/null; then actual=yes; fi
    [[ $actual == "$1" ]] || { echo "Approval: expected $1, got $actual for: $2"; exit 1; }
}
expect_approval no 'no release PR'
release_pulls() { approved_pull; }
expect_approval yes 'reviewed release PR'
while IFS= read -r change; do
    release_pulls() { approved_pull | jq "$change"; }
    expect_approval no "$change"
done <<'CHANGES'
.[0].body = null
.[0].body = "Release"
.[0].body = "Not yet: Migrations reviewed: abc"
.[0].body = "Migrations reviewed: abcd"
.[0].head.sha = "later"
.[0].merged_at = null
.[0].merge_commit_sha = "other"
.[0].base.ref = "staging"
.[0].head.ref = "topic"
.[0].head.repo.full_name = "fork/KrishiBondhu"
.[0].author_association = "NONE"
CHANGES
release_pulls() { return 22; }
expect_approval no 'GitHub unavailable'
release_pulls() { echo 'not json'; }
expect_approval no 'unreadable answer'
release_pulls() { echo '[]'; }
echo new > "$state/reviewed"
expect_approval yes 'SHA approved on the server'
rm "$state/reviewed"
echo 'Migration approval checks passed'

# Preserve errexit inside the subprocess, even when testing a failure.
expect_failure() {
    set +e
    (set -e; production) > "$sandbox/log" 2>&1
    local result=$?
    set -e
    [[ $result != 0 && $(cat "$state/live") == old && $(cat "$root/source/version") == old ]]
}
expect_failure
grep -q 'Migration review required' "$sandbox/log"
release_pulls() { approved_pull; }
touch "$root/build-fail"
expect_failure
[[ -e $state/hold ]]
rm "$root/build-fail" "$state/hold"
sleep 1
expect_failure
grep -q 'Restoring app only' "$sandbox/log"
[[ -e $state/hold && ! -e $root/unhealthy ]]
echo 'Migration, failed build and failed health check safeguards passed'
