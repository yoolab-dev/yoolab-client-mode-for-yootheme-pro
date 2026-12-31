# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh, upgrade.sh and stress.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-client-mode-for-yootheme-pro
lab=clientmode-hardening-lab # the containers are named after it
declare -A base=([wordpress]=http://localhost:8850 [joomla]=http://localhost:8851 [joomla54]=http://localhost:8852)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose exec -T wp-cli wp "$@" 2>/dev/null; }
prefix() { if [[ "$1" == wordpress ]]; then echo wp_; else compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; fi; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N <<<"${2//#__/$(prefix "$1")}"; } # <site> <statement>; #__ is the site's prefix
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }
seed() { if [[ "$1" == wordpress ]]; then wp eval-file /tests/seed-wordpress.php; else compose exec -T "$1" php /tests/seed-joomla.php; fi >/dev/null; } # <site>: users, their groups, the test page
install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/plugin-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/plugin-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
    fi
}
switch() { # <site> <on|off>; Joomla in the database, because 5.4 has no extension:enable command
    if [[ "$1" == wordpress ]]; then
        wp plugin "$([[ $2 == on ]] && echo activate || echo deactivate)" "$slug" >/dev/null || true
    else
        sql "$1" "UPDATE #__extensions SET enabled = $([[ $2 == on ]] && echo 1 || echo 0) WHERE element = 'clientmode' AND folder = 'system'"
        compose exec -T "$1" sh -c 'rm -rf cache/com_plugins administrator/cache/com_plugins'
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
            [[ "$1" != wordpress ]] || docker exec "$lab-wordpress-1" cat wp-content/debug.log | between "$2" "$end"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
