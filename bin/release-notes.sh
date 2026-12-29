#!/usr/bin/env bash
# Read one release section. Both local tagging and the release workflow use this check.
set -euo pipefail
version=${1:-}
[[ "$version" =~ ^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]] || {
    echo 'Expected a version in X.Y.Z format.' >&2
    exit 1
}
if [[ "$version" == 0.1.11 ]]; then
    echo 'NexForms 0.1.11 was withdrawn. Choose a new version.' >&2
    exit 1
fi

awk -v version="$version" '
    /^## / {
        active = ($0 == "## " version)
        if (active) sections++
        next
    }
    active {
        print
        if (NF) has_notes = 1
    }
    END { if (sections != 1 || !has_notes) exit 1 }
' CHANGELOG.md || {
    echo "Expected exactly one non-empty ## $version section in CHANGELOG.md." >&2
    exit 1
}
