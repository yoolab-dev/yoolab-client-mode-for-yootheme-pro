#!/usr/bin/env bash
# End-to-end suite on the lab (tests/e2e/lab/setup.sh first): installs the built zip, then runs the server checks
# (attack.py), the injected faults (faults.py), the browser flows (ui-client.js, ui-agency.js, ui-visitor.js), and the
# keyboard and axe-core on what the plugin shows, held against the same pages with the plugin off (a11y.e2e.js).
# PHP must report nothing about the plugin meanwhile, outside the injected faults; the WordPress sites and the two sites on
# the newest PHP report everything, deprecations and notices included.
#
# Usage: tests/e2e/run.sh [--no-ui] [wordpress|joomla|joomla54|wordpress-php86|joomla-php85 ...]
#   (default: all five; at the same time, the output comes site by site)
#   LANE=<n>: on a copy of the lab (lab/compose.sh), so that several browsers can run at the same time.
#   BUILT=1, dist/ holds the build already: always so here, this script never builds.
#   Needs `bin/build.sh all 0.0.0-dev`. PW or PLAYWRIGHT_CLI=<playwright-cli>, SHOTS=<directory for screenshots>.
#   The server checks and the injected faults need no browser: they run with Chrome only (BROWSER is empty or chrome). FAULTS=0 skips the faults.
#   VERSION=<x.y.z> tests the zips of a release instead.
#   The keyboard and axe-core (a11y.e2e.js) need `npm ci` once. A11Y=0 leaves them out, A11Y=only runs nothing else.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
cd "$root"

ui="${UI:-1}"
if [[ "${1:-}" == --no-ui ]]; then ui=0; shift; fi
targets=("$@")
((${#targets[@]})) || targets=("${all_sites[@]}")
pw="${PW:-${PLAYWRIGHT_CLI:-playwright-cli}}"
shots="${SHOTS:-$(mktemp -d)}"
version="${VERSION:-0.0.0-dev}"
a11y="${A11Y:-1}"
if ((ui)) && [[ "$a11y" != 0 && ! -f "$root/node_modules/axe-core/axe.min.js" ]]; then
    echo "e2e: node_modules/axe-core/axe.min.js is missing, run: npm ci" >&2
    exit 2
fi
for target in "${targets[@]}"; do
    [[ -n "${base[$target]:-}" ]] || { echo "e2e: unknown target '$target' (${all_sites[*]})" >&2; exit 2; }
done
if ((${#targets[@]} > 1)); then
    SHOTS="$shots" UI="$ui" side_by_side "$here/run.sh" "${targets[@]}"
    exit
fi
session="clientmode-e2e${LANE:+-$LANE}-$target" # one browser per site

install_plugin() { # <target>
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" rewrite structure '/%postname%/' >/dev/null
        wp_on "$1" plugin install "/dist/$slug-wordpress-$version.zip" --force --activate >/dev/null
    else
        # The Joomla CLI refuses packages outside the site root.
        compose exec -T -u www-data "$1" cp "/dist/$slug-joomla-$version.zip" tmp/clientmode.zip
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/clientmode.zip -n >/dev/null
    fi
}

# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
# disappears on this machine, and one does whenever any Docker container starts or stops. A flow that lost a file of the lab
# this way proves nothing, pass or fail: that run is void and is repeated, three times at most. No other failure is repeated.
watched() { # the flow on stdin; prints it wrapped, so that a void run ends in "NETWORK CHANGED"
    cat <<'JS'
async page => {
  const dropped = [];
  let cut = 0, failed = 0;
  // a11y.e2e.js opens browser profiles of its own and hands each of them to `lost` too.
  const lost = request => {
    const reason = request.failure()?.errorText;
    if (reason === 'net::ERR_NETWORK_CHANGED' && /^http:\/\/(localhost|127\.0\.0\.\d+):/.test(request.url())) dropped.push(request.url());
    if (request.resourceType() === 'fetch') { if (/^(NS_BINDING_ABORTED|Load request cancelled)$/.test(reason)) cut++; else failed++; }
  };
  // Firefox and WebKit report a script error when a flow leaves a page whose own request still waits for its answer: YOOtheme's
  // list of pages, Joomla's scheduler, with this plugin off too. Such an error goes from the list, one for each request that was
  // cut off. When any request failed for another reason, they all stay.
  const unexplained = errors => { let left = failed ? 0 : cut; return errors.filter(error => !(/NetworkError when attempting to fetch resource|Load failed/.test(error) && left-- > 0)); };
  page.context().on('requestfailed', lost);
  const test =
JS
    cat
    cat <<'JS'
  ;
  let result, error;
  try { result = await test(page); } catch (thrown) { error = thrown; }
  page.context().off('requestfailed', lost);
  if (dropped.length) throw new Error(`NETWORK CHANGED: Chrome dropped ${dropped.length} requests, the first ${dropped[0]}`);
  if (error) throw error;
  return result;
}
JS
}
in_browser() { # <file with a wrapped flow>: $out is what it answers; status 75 = void, see watched
    out="$("$pw" -s="$session" --raw run-code --filename="$1" 2>&1)" || true # a crashed flow prints its error, which has no PASS
    if grep -qE 'NETWORK CHANGED: Chrome dropped [0-9]+' <<<"$out"; then # with the number: an error repeats the code too
        echo "void, run again: $(grep -m1 -oE 'Chrome dropped [0-9]+ [^"]*' <<<"$out" | cut -c1-200)"
        return 75
    fi
}
void() { # <target> <what>: three void runs in a row
    echo "FAIL  $1 $2: void three times, too many containers start and stop on this machine"
    failed=1
}

browser() { # <target>
    local target="$1" style=0 flow ids id plain out try status
    [[ "$target" == wordpress* ]] || style="$(seed "$target" style)"
    for flow in client agency visitor; do
        for try in 1 2 3; do
            ids="$(seed "$target" | tail -2)"
            plain="${ids%%$'\n'*}" id="${ids##*$'\n'}"
            [[ "$flow" != visitor ]] || python3 "$here/attack.py" "$target" plant || failed=1
            sed "s/'CMS'/'$(kind "$target")'/; s|LAB_BASE|${base[$target]}|; s/PLAIN/$plain/g; s/PID/$id/; s/STYLE/$style/; s|SHOTS/|$shots/$target-|g; s/=PID/=$id/g" "$here/ui-$flow.js" | watched >"$shots/$target-$flow.js"
            echo "== $target, browser, $flow"
            status=0
            in_browser "$shots/$target-$flow.js" || status=$?
            [[ $status == 75 && $try != 3 ]] || break
        done
        if [[ $status == 75 ]]; then void "$target" "$flow"; continue; fi
        out="$(sed 's/\\n/\n/g; s/^"//; s/"$//' <<<"$out")"
        echo "$out"
        if grep -q '^FAIL' <<<"$out" || ! grep -q '^PASS' <<<"$out"; then failed=1; fi
    done
}

fill() { # <file> NAME=value or NAME=@file ...: prints the file with each NAME replaced by its value
    python3 -Ic 'import sys
text = open(sys.argv[1]).read()
for pair in sys.argv[2:]:
    name, _, value = pair.partition("=")
    text = text.replace(name, open(value[1:]).read().strip() if value.startswith("@") else value)
sys.stdout.write(text)' "$@"
}
accessible() { # <target>: a11y.e2e.js with the plugin off, which is the measure, then with it on
    local target="$1" style=0 ids id mode out try status json saw="$shots/$1-a11y-seen.json"
    [[ "$target" == wordpress* ]] || style="$(seed "$target" style)"
    echo null >"$saw"
    for mode in without with; do
        for try in 1 2 3; do
            ids="$(seed "$target" | tail -2)"
            id="${ids##*$'\n'}"
            [[ $mode == with ]] || off=1
            switch "$target" "$([[ $mode == with ]] && echo on || echo off)" # after the seed, which turns the plugin on in Joomla
            sleep 3 # OPcache looks at files again every 2 s
            fill "$here/a11y.e2e.js" SITE_NAME="$target" CMS_KIND="$(kind "$target")" LAB_BASE="${base[$target]}" PAGE_ID="$id" STYLE_ID="$style" RUN_MODE="$mode" \
                WANTED_BROWSER="${BROWSER:-chrome}" BEFORE_JSON="@$saw" | watched >"$shots/$target-a11y.js"
            echo "== $target, browser, keyboard and axe-core $mode the plugin"
            status=0
            in_browser "$shots/$target-a11y.js" || status=$?
            [[ $status == 75 && $try != 3 ]] || break
        done
        if [[ $status == 75 ]]; then
            void "$target" "keyboard and axe-core $mode the plugin"
        elif ! json="$(grep -m1 -E '^"[[{]' <<<"$out" | jq -r fromjson 2>/dev/null)" || [[ -z "$json" ]]; then
            echo "FAIL  $target keyboard and axe-core $mode the plugin: no result"
            head -c 1500 <<<"$out"
            failed=1
        else
            jq -r '.notes[] | "note \(.)"' <<<"$json"
            jq -r '.results[] | if .pass then "PASS  \(.name)" else "FAIL  \(.name)  -> \(.detail)" end' <<<"$json"
            [[ "$(jq '.results | all(.pass)' <<<"$json")" == true ]] || failed=1
            echo "$json" >"$shots/$target-a11y-$mode.json" # what was seen, to look at after a failure
            jq -c .seen <<<"$json" >"$saw"
            continue
        fi
        break # without a measure there is nothing to hold the plugin against
    done
    switch "$target" on
    off=0
}

if ((ui)); then
    # Its own playwright-cli workspace, so other sessions are not touched.
    mkdir -p .playwright
    off=0 # 1 while accessible() has the plugin switched off
    # shellcheck disable=SC2329 # called by the trap
    close_down() { # a run that is stopped halfway leaves the site with the plugin on, too
        ((off == 0)) || switch "$target" on || true
        "$pw" -s="$session" close >/dev/null 2>&1 || true
    }
    trap close_down EXIT
    "$pw" -s="$session" open --headed about:blank >/dev/null
fi
runs "$target"
# WordPress loads the build that is installed while it puts the new one over it: switched off first, what that one says
# is not counted for this one, and the new one is switched on by its own code.
[[ "$target" != wordpress* ]] || wp_on "$target" plugin deactivate "$slug" >/dev/null 2>&1 || true
since="$(log_mark "$target")"
install_plugin "$target"
sleep 3 # OPcache looks at files again every 2 s
if [[ "${BROWSER:-chrome}" == chrome && "$a11y" != only ]]; then
    echo "== $target, server"
    python3 "$here/attack.py" "$target" || failed=1
    silent "$target" "during the server checks" "$since"
    # The faults make PHP and the plugin speak on purpose: faults.py reads the log itself.
    ((${FAULTS:-1} == 0)) || python3 "$here/faults.py" "$target" || failed=1
    since="$(log_mark "$target")"
fi
if ((ui)); then
    [[ "$a11y" == only ]] || browser "$target"
    [[ "$a11y" == 0 ]] || accessible "$target"
    silent "$target" "in the browser" "$since"
fi
echo "screenshots: $shots"
exit "$failed"
