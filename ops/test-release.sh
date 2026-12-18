#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/release.sh"
fixture() {
    jq -n --arg branch "$1" --arg event "$2" --arg result "$3" --arg actor "$4" '
        {workflow_runs: [{head_repository:{full_name:"imoooooooon/KrishiBondhu"},
        head_branch:$branch,event:$event,actor:{login:$actor},run_number:22,
        status:"completed",conclusion:$result,head_sha:"new"}]}'
}
expect() {
    local actual
    actual=$(select_run "$1" "$2" | cut -f1)
    [[ $actual == "$3" ]] || { echo "Expected [$3], got [$actual]"; exit 1; }
}
fixture main push success jarifff | expect main '' new
fixture main pull_request success jarifff | expect main '' ''
fixture staging push success jarifff | expect main '' ''
fixture main push success jarifff | jq '.workflow_runs[0].head_repository.full_name="fork/KrishiBondhu"' | expect main '' ''
fixture jarif/topic push success jarifff | expect jarif jarifff new
fixture jarif/topic push success mugdhoo44 | expect jarif jarifff ''
fixture jarif/topic push failure jarifff | jq '.workflow_runs += [.workflow_runs[0] + {run_number:21,conclusion:"success"}]' | expect jarif jarifff ''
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
echo new > "$state/reviewed"
touch "$root/build-fail"
expect_failure
[[ -e $state/hold ]]
rm "$root/build-fail" "$state/hold"
sleep 1
expect_failure
grep -q 'Restoring app only' "$sandbox/log"
[[ -e $state/hold && ! -e $root/unhealthy ]]
echo 'Migration, failed build and failed health check safeguards passed'
