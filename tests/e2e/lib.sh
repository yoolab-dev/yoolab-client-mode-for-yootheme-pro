# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-client-mode-for-yootheme-pro
lab="clientmode-hardening-lab${LANE:+-$LANE}" # the containers are named after it; LANE: a copy, see lab/compose.sh
host="$([[ -n "${LANE:-}" ]] && echo "127.0.0.$((LANE + 1))" || echo localhost)"
# A name that starts with "wordpress" is a WordPress site, any other a Joomla site. The last two run the newest PHP.
all_sites=(wordpress joomla joomla54 wordpress-php86 joomla-php85)
declare -A base=([wordpress]="http://$host:8850" [joomla]="http://$host:8851" [joomla54]="http://$host:8852"
    [wordpress-php86]="http://$host:8853" [joomla-php85]="http://$host:8854")
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54 [wordpress-php86]=wordpress86 [joomla-php85]=joomla85)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp_on() { compose exec -T "wp-cli${1#wordpress}" wp "${@:2}" 2>/dev/null; } # <site> <arguments>; each WordPress site has a wp-cli of its own
kind() { [[ "$1" == wordpress* ]] && echo wordpress || echo joomla; } # <site>: which package it takes
prefix() { if [[ "$1" == wordpress* ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${2//#__/$(prefix "$1")}"; } # <site> <statement>; #__ is the site's prefix
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }
# As the web server's user: the first request or command after a clean of Joomla 6's cache makes the folder for its languages.
# When root makes it, every page of the administrator ends in an error 500 from then on.
seed() { # <site> [arguments]: users, their groups, the test page; prints what the script reports
    if [[ "$1" == wordpress* ]]; then wp_on "$1" eval-file /tests/seed-wordpress.php; else compose exec -T -u www-data "$1" php /tests/seed-joomla.php "${@:2}"; fi
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    said=
    if [[ "$1" == wordpress* ]]; then
        compose cp "$2" "$1:/var/www/html/plugin-test.zip" >/dev/null 2>&1
        said="$(compose exec -T "wp-cli${1#wordpress}" wp plugin install /var/www/html/plugin-test.zip --force --activate 2>&1)"
        compose exec -T "$1" rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)"
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'clientmode' AND folder = 'system'"
        compose exec -T "$1" sh -c 'rm -rf cache/com_plugins administrator/cache/com_plugins'
    fi
}
runs() { # <site>: the versions under test, for the record of a run
    if [[ "$1" == wordpress* ]]; then
        echo "$1: WordPress $(wp_on "$1" core version), YOOtheme Pro $(wp_on "$1" theme get yootheme --field=version), PHP $(compose exec -T "$1" php -r 'echo PHP_VERSION;')"
    else
        compose exec -T "$1" php -r 'define("_JEXEC", 1); require "libraries/src/Version.php";
            echo $argv[1], ": Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", YOOtheme Pro ", simplexml_load_file("templates/yootheme/templateDetails.xml")->version, ", PHP ", PHP_VERSION, "\n";' "$1"
    fi
}
side_by_side() { # <script> <site...>: the script for each site, all at the same time; the output comes site by site
    local script="$1" site out status=0 children
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Each suite cleans up after itself, so whoever stops this one stops those too.
    # shellcheck disable=SC2064 # the folder is known now
    trap "rm -rf '${out:?}'" EXIT
    trap 'mapfile -t children < <(pgrep -P "$(IFS=,; echo "${jobs[*]}")"); kill "${jobs[@]}" "${children[@]}" 2>/dev/null; wait; exit 1' INT TERM
    for site in "$@"; do
        BUILT=1 "$script" "$site" >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    trap - EXIT INT TERM
    return "$status"
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it. WordPress has a file of its own besides the container's output
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2; [ ! -f wp-config.php ] || { echo "$1" >>wp-content/debug.log; chown www-data: wp-content/debug.log; }' sh "$line"
    echo "$line"
}
between() { # <line> <line>: what stands between them; fails when one is missing
    awk -v from="$1" -v to="$2" 'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }'
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | between "$2" "$end")"; then
            echo "$text"
            [[ "$1" != wordpress* ]] || docker exec "$lab-$1-1" cat wp-content/debug.log | between "$2" "$end"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
silent() { # <site> <when> <a line of log_mark>: since then PHP reported nothing about this plugin (its files, its name), and the plugin no fault of its own.
    # What PHP says about other code is printed as a note. The WordPress sites and the two on the newest PHP report
    # everything; the Joomla sites on PHP 8.4 keep their image's list, without notices and deprecations.
    local logged said ours faults
    logged="$(log_since "$1" "$3")" || { failed=1; return; }
    said="$({ grep -oE 'PHP (Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error):.*' || true; } <<<"$logged" | sed -E 's/, referer: .*//' | sort | uniq -c | sort -rn)"
    ours="$({ grep -iE 'client.?mode' || true; } <<<"$said")"
    faults="$({ grep -E 'clientmode \{"event":"failed"' || true; } <<<"$logged" | sed -E 's/^.*(clientmode \{)/\1/; s/, referer: .*//' | sort | uniq -c | sort -rn)"
    { grep -viE 'client.?mode' || true; } <<<"$said" | sed -E "/^\$/d; s/^ *([0-9]+) /note $1 $2, PHP about other code, \\1 times: /" | cut -c1-400
    quiet "$1 $2: PHP reports nothing about the plugin" "$ours"
    quiet "$1 $2: the plugin logs no fault of its own" "$faults"
}
quiet() { # <name> <lines counted by uniq -c>: a check that says so when it passes too, as the other parts of the suite do
    if [[ -z "$2" ]]; then passed=$((passed + 1)); echo "PASS  $1"; return; fi
    echo "FAIL  $1"
    failed=1
    sed -E 's/^ *([0-9]+) /    \1 times: /' <<<"$2" | cut -c1-600
}
