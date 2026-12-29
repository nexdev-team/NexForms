#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
notes() { bash "$root/bin/release-notes.sh" "$1"; }
reject() {
    if notes "$1" > output 2> error; then
        echo "Unexpectedly accepted $1" >&2
        exit 1
    fi
}
cat > CHANGELOG.md <<'MD'
## 0.1.12
New release
### Details
Keep this section
## 0.1.11
Withdrawn
## 0.1.10
Previous release
MD
reject 0.1.11
grep -q 'withdrawn' error
reject 0.1.011
reject 0x1x12
reject 0.1.1
[[ "$(notes 0.1.12)" == $'New release\n### Details\nKeep this section' ]]
[[ "$(notes 0.1.10)" == 'Previous release' ]]
printf '## 0.1.12\nDuplicate\n## 0.1.13\n   \n' >> CHANGELOG.md
reject 0.1.12
reject 0.1.13
echo 'PASS release notes, withdrawn version, exact headings, missing, duplicate and blank entries'
