#!/usr/bin/env bash
# Upgrade test on the lab's sites, the way a site owner does it:
#   1. the published release FROM is installed and a client edits a page with it;
#   2. the zip in dist/ is refused while the CMS says it is one step older than the plugin's minimum (WordPress: the version
#      before it; Joomla: the patch before the minimum of the site's own line), and FROM stays;
#      then it is installed over FROM: still active, clients still the same people, layouts untouched, new code running;
#   3. a made-up later version is offered by the update file and installed by the CMS's own updater, and a
#      package that does not match its checksum is refused.
# GitHub is played by files on the site itself: WordPress through a must-use plugin that answers for
# github.com, Joomla through the update address in its database. Not covered: GitHub's own redirects.
#
# Usage: bin/build.sh all <version> && VERSION=<version> tests/e2e/upgrade.sh [wordpress|joomla|joomla54|wordpress-php86|joomla-php85|all]
#   FROM=0.3.0 (default: the last published release) · needs gh to download that release
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="${all_sites[*]}"
version="${VERSION:-0.0.0-dev}"
from="${FROM:-0.3.0}"
later=9.9.9
repo=yoolab-dev/yoolab-client-mode-for-yootheme-pro
work="$(mktemp -d)"
fake=wp-content/mu-plugins/clientmode-github.php
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    for site in $sites; do
        older "$site" 0 || true
        compose exec -T "$site" sh -c "rm -rf release-test $([[ $site != wordpress* ]] || echo "$fake")" || true
    done
    rm -rf "${work:?}"
}
trap cleanup EXIT

[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
gh release download "v$from" --repo "$repo" --dir "$work/from" >/dev/null
(cd "$work/from" && sha256sum --quiet -c SHA256SUMS)
DIST="$work/later" "$root/bin/build.sh" all "$later" >/dev/null

# What a site is told before it downloads anything: the minimums in the two update files of this build.
wp_minimum="$(sed -n 's/^ \* Requires at least: *//p' "$root/build/wordpress/$slug.php")"
read -r joomla6_minimum joomla5_minimum < <(sed -nE "s/.*'>='\) \? '([0-9.]+)' : '([0-9.]+)';.*/\1 \2/p" "$root/build/joomla/script.php")
mapfile -t platforms < <(grep -oE '<targetplatform[^>]*>' "$root/dist/clientmode-joomla-update.xml")
check "the WordPress update file asks for WordPress $wp_minimum and PHP 8.4" [ "$(jq -r '"\(.requires) \(.requires_php)"' "$root/dist/$slug-wordpress-update.json")" = "$wp_minimum 8.4" ]
check "the Joomla update file offers this build to Joomla 5.4 and to 6.2 or newer only (${platforms[0]:-nothing})" [ "${platforms[0]:-}" = '<targetplatform name="joomla" version="(5\.4|6\.[2-9])\."/>' ]
check "and the older security release in it keeps its own lines (${platforms[1]:-nothing})" [ "${platforms[1]:-}" = "$(grep -oE '<targetplatform[^>]*>' "$root/bin/last-security-release.xml")" ]

lower() { # <site>: one step below the plugin's minimum there
    local minimum="$joomla6_minimum"
    [[ "$1" != joomla54 ]] || minimum="$joomla5_minimum"
    if [[ "$1" == wordpress* ]]; then awk -F. '{ print ($2 > 0 ? $1 "." $2 - 1 : $1 - 1 ".9") }' <<<"$wp_minimum"; else echo "${minimum%.*}.$((${minimum##*.} - 1))"; fi
}
refusal() { # <site>: what its installer says then
    local minimum="$joomla6_minimum"
    [[ "$1" != joomla54 ]] || minimum="$joomla5_minimum"
    if [[ "$1" == wordpress* ]]; then echo "Your WordPress version is $(lower "$1"), however the uploaded plugin requires $wp_minimum"; else echo "needs Joomla $minimum or newer (this site runs $(lower "$1"))"; fi
}
older() { # <site> <1|0>: the CMS says it runs that version, or its own again
    local file=libraries/src/Version.php change
    change="s/PATCH_VERSION = .*;/PATCH_VERSION = $(lower "$1" | sed 's/.*\.//');/"
    if [[ "$1" == wordpress* ]]; then
        file=wp-includes/version.php
        change="s/^\\\$wp_version = .*;/\\\$wp_version = '$(lower "$1")';/"
    fi
    if [[ "$2" == 1 ]]; then
        compose exec -T "$1" cp -p "$file" /tmp/clientmode-version
        compose exec -T "$1" sed -i "$change" "$file"
    else
        compose exec -T "$1" sh -c "[ ! -f /tmp/clientmode-version ] || { cp -p /tmp/clientmode-version $file && rm /tmp/clientmode-version; }"
    fi
}

installed() { # <site>: version as the CMS sees it, and whether it is on
    if [[ "$1" == wordpress* ]]; then
        echo "$(wp_on "$1" plugin get "$slug" --field=version) $(wp_on "$1" plugin get "$slug" --field=status)"
    else
        sql "$1" "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')), IF(enabled = 1, ' active', ' inactive')) FROM #__extensions WHERE element = 'clientmode' AND folder = 'system'"
    fi
}
layouts() { # <site>: a fingerprint of every saved page
    if [[ "$1" == wordpress* ]]; then sql "$1" "SELECT COUNT(*), SUM(CRC32(post_content)) FROM #__posts WHERE post_status != 'auto-draft'"; else sql "$1" "SELECT COUNT(*), SUM(CRC32(\`fulltext\`)), SUM(CRC32(introtext)) FROM #__content"; fi
}
# shellcheck disable=SC2329 # called through check
works() { python3 "$here/works.py" "$1"; } # <site>: a client saves a released text and nothing else
publish() { # <site>: puts the later release where the site will look for it
    compose exec -T "$1" rm -rf release-test
    compose cp "$work/later" "$1:/var/www/html/release-test" >/dev/null 2>&1
    compose exec -T "$1" chown -R www-data: release-test
}
joomla_update() { # <site>: Extensions → Update, as an administrator; prints the page's messages
    local admin="${base[$1]}/administrator/index.php" jar="$work/$1.cookies" id
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    [[ -s "$jar" ]] || curl -s -L -o /dev/null -b "$jar" -c "$jar" --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 \
        -d option=com_login -d task=login -d "$(curl -s -c "$jar" "$admin" | token)=1" "$admin"
    compose exec -T -u www-data "$1" php cli/joomla.php update:extensions:check -n >/dev/null
    id="$(sql "$1" "SELECT update_id FROM #__updates WHERE element = 'clientmode' AND version = '$later'")"
    [[ -n "$id" ]] || { echo "no update offered"; return; }
    curl -s -L -b "$jar" -c "$jar" -d option=com_installer -d task=update.update -d "cid[]=$id" \
        -d "$(curl -s -b "$jar" -c "$jar" "$admin?option=com_installer&view=update" | token)=1" "$admin?option=com_installer&view=update"
}

for site in $sites; do
    kind="$(kind "$site")"
    runs "$site"
    # A clean start: uninstalled, so nothing of an earlier run counts as kept.
    if [[ "$site" == wordpress* ]]; then
        wp_on "$site" plugin is-installed "$slug" && wp_on "$site" plugin uninstall "$slug" --deactivate >/dev/null
    else
        id="$(sql "$site" "SELECT extension_id FROM #__extensions WHERE element = 'clientmode' AND folder = 'system'")"
        [[ -z "$id" ]] || compose exec -T -u www-data "$site" php cli/joomla.php extension:remove "$id" -n >/dev/null
    fi
    sleep 3 # OPcache

    install_zip "$site" "$work/from/$slug-$kind-$from.zip"
    switch "$site" on
    sleep 3
    check "$site $from installed" [ "$(installed "$site")" = "$from active" ]
    seed "$site" >/dev/null
    check "$site $from: a client edits" works "$site"
    before="$(layouts "$site")"

    # Refused one step below the minimum, accepted right after on the site's real version: same zip, same installer.
    older "$site" 1
    install_zip "$site" "$root/dist/$slug-$kind-$version.zip" || true
    older "$site" 0
    said="$(tr -s '[:space:]' ' ' <<<"$said")" # Joomla's console breaks its lines at 80 characters
    check "$site told to be $(lower "$site"), below the minimum: the installer says what it runs and what is needed (${said:0:300})" has "$said" "$(refusal "$site")"
    check "$site below the minimum: $version is refused, $from stays" [ "$(installed "$site")" = "$from active" ]

    since="$(log_mark "$site")"
    install_zip "$site" "$root/dist/$slug-$kind-$version.zip"
    sleep 3
    check "$site $version installed over it, still on" [ "$(installed "$site")" = "$version active" ]
    check "$site layouts untouched" [ "$(layouts "$site")" = "$before" ]
    check "$site a client still edits" works "$site"
    before="$(layouts "$site")"

    publish "$site"
    if [[ "$site" == wordpress* ]]; then
        compose exec -T "$site" sh -c "mkdir -p wp-content/mu-plugins && cat >$fake" <<'PHP'
<?php
add_filter('pre_http_request', function ($reply, $args, $url) {
    if (!str_starts_with($url, 'https://github.com/yoolab-dev/yoolab-client-mode-for-yootheme-pro/releases/')) {
        return $reply;
    }
    $file = ABSPATH . 'release-test/' . basename($url);
    if (!empty($args['stream'])) {
        copy($file, $args['filename']);
    }
    return ['headers' => [], 'body' => empty($args['stream']) ? file_get_contents($file) : '', 'response' => ['code' => is_file($file) ? 200 : 404, 'message' => ''], 'cookies' => [], 'filename' => $args['filename']];
}, 10, 3);
PHP
        wp_on "$site" transient delete update_plugins --network >/dev/null
        check "$site offers $later" [ "$(wp_on "$site" plugin list --name="$slug" --field=update_version)" = "$later" ]
        # shellcheck disable=SC2016 # PHP code
        row="$(wp_on "$site" --user=admin eval 'require_once ABSPATH . "wp-admin/includes/admin.php"; set_current_screen("plugins"); $file = "yoolab-client-mode-for-yootheme-pro/yoolab-client-mode-for-yootheme-pro.php"; wp_plugin_update_row($file, get_plugins()[$file]);')"
        check "$site shows the notice on the plugins screen" grep -qE 'There is a new version of Yoolab Client Mode' <<<"$row"
        compose exec -T "$site" sh -c "echo changed >> release-test/$slug-wordpress-$later.zip"
        compose exec -T "wp-cli${site#wordpress}" wp plugin update "$slug" >"$work/out.txt" 2>&1 || true
        check "$site refuses a zip that does not match" has "$(cat "$work/out.txt")" 'does not match the checksum'
        check "$site keeps $version then" [ "$(installed "$site")" = "$version active" ]
        publish "$site"
        wp_on "$site" plugin update "$slug" >/dev/null || true
    else
        # Only the addresses change; the file is the one a release would carry.
        compose exec -T "$site" sed -i "s|https://github.com/$repo/releases/download/v$later/|http://localhost/release-test/|" release-test/clientmode-joomla-update.xml
        check "$site update address registered" [ "$(sql "$site" "SELECT COUNT(*) FROM #__update_sites WHERE location LIKE 'https://github.com/$repo/%/clientmode-joomla-update.xml' AND enabled = 1")" = 1 ]
        sql "$site" "UPDATE #__update_sites SET location = 'http://localhost/release-test/clientmode-joomla-update.xml' WHERE location LIKE '%clientmode-joomla-update.xml'"
        compose exec -T "$site" sh -c "echo changed >> release-test/$slug-joomla-$later.zip"
        joomla_update "$site" >"$work/out.txt"
        check "$site refuses a zip that does not match" [ "$(installed "$site")" = "$version active" ]
        check "$site had offered $later" lacks "$(cat "$work/out.txt")" 'no update offered'
        compose cp "$work/later/$slug-joomla-$later.zip" "$site:/var/www/html/release-test/" >/dev/null 2>&1
        joomla_update "$site" >"$work/out.txt"
    fi
    sleep 3
    check "$site updated to $later by the CMS, still on" [ "$(installed "$site")" = "$later active" ]
    check "$site layouts untouched by the update" [ "$(layouts "$site")" = "$before" ]
    check "$site a client edits after the update" works "$site"
    silent "$site" "through the install and the update" "$since"
done
finish
