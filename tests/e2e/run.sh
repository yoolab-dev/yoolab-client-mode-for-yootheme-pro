#!/usr/bin/env bash
# End-to-end suite on the lab (tests/e2e/lab/setup.sh first): installs the built zip, then runs the server checks
# (attack.py), the injected faults (faults.py) and the browser flows (ui-client.js, ui-agency.js, ui-visitor.js).
#
# Usage: tests/e2e/run.sh [--no-ui] [wordpress|joomla|joomla54 ...]   (default: all three; at the same time, the output comes site by site)
#   Needs `bin/build.sh all 0.0.0-dev`. PW=<playwright-cli>, SHOTS=<directory for screenshots>.
#   The server checks and the injected faults need no browser: they run with Chrome only (BROWSER is empty or chrome). FAULTS=0 skips the faults.
#   VERSION=<x.y.z> tests the zips of a release instead.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cd "$root"

ui="${UI:-1}"
if [[ "${1:-}" == --no-ui ]]; then ui=0; shift; fi
targets=("$@")
((${#targets[@]})) || targets=(wordpress joomla joomla54)
pw="${PW:-$HOME/.claude/node_modules/.bin/playwright-cli}"
shots="${SHOTS:-$(mktemp -d)}"
version="${VERSION:-0.0.0-dev}"
for target in "${targets[@]}"; do
    [[ -n "${base[$target]:-}" ]] || { echo "e2e: unknown target '$target' (wordpress|joomla|joomla54)" >&2; exit 2; }
done
if ((${#targets[@]} > 1)); then
    SHOTS="$shots" UI="$ui" side_by_side "$here/run.sh" "${targets[@]}"
    exit
fi
session="clientmode-e2e-$target" # one browser per site

seed() { # <target> [arguments]
    local target="$1"
    shift
    if [[ "$target" == wordpress ]]; then wp eval-file /tests/seed-wordpress.php; else compose exec -T "$target" php /tests/seed-joomla.php "$@"; fi
}

install_plugin() { # <target>
    if [[ "$1" == wordpress ]]; then
        wp rewrite structure '/%postname%/' >/dev/null
        wp plugin install "/dist/$slug-wordpress-$version.zip" --force --activate >/dev/null
    else
        # The Joomla CLI refuses packages outside the site root.
        compose exec -T -u www-data "$1" cp "/dist/$slug-joomla-$version.zip" tmp/clientmode.zip
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/clientmode.zip -n >/dev/null
    fi
}

browser() { # <target>
    local target="$1" port="${base[$1]##*:}" style=0 flow ids id plain out
    [[ "$target" == wordpress ]] || style="$(seed "$target" style)"
    for flow in client agency visitor; do
        ids="$(seed "$target" | tail -2)"
        plain="${ids%%$'\n'*}" id="${ids##*$'\n'}"
        [[ "$flow" != visitor ]] || python3 "$here/attack.py" "$target" plant || failed=1
        sed "s/'CMS'/'$target'/; s/PORT/$port/; s/PLAIN/$plain/g; s/PID/$id/; s/STYLE/$style/; s|SHOTS/|$shots/$target-|g; s/=PID/=$id/g" "$here/ui-$flow.js" >"$shots/$target-$flow.js"
        echo "== $target, browser, $flow"
        out="$("$pw" -s="$session" --raw run-code --filename="$shots/$target-$flow.js" 2>&1 | sed 's/\\n/\n/g; s/^"//; s/"$//')" || true # a crashed flow prints its error, which has no PASS
        echo "$out"
        if grep -q '^FAIL' <<<"$out" || ! grep -q '^PASS' <<<"$out"; then failed=1; fi
    done
}

if ((ui)); then
    # Its own playwright-cli workspace, so other sessions are not touched.
    mkdir -p .playwright
    trap '"$pw" -s="$session" close >/dev/null 2>&1 || true' EXIT
    "$pw" -s="$session" open --headed about:blank >/dev/null
fi
install_plugin "$target"
sleep 3 # OPcache looks at files again every 2 s
if [[ "${BROWSER:-chrome}" == chrome ]]; then
    echo "== $target, server"
    python3 "$here/attack.py" "$target" || failed=1
    ((${FAULTS:-1} == 0)) || python3 "$here/faults.py" "$target" || failed=1
fi
if ((ui)); then browser "$target"; fi
echo "screenshots: $shots"
exit "$failed"
