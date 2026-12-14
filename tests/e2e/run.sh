#!/usr/bin/env bash
# Runs the browser checks against the local sandbox (page-builder/sandbox):
#   WordPress http://localhost:8080 and Joomla http://localhost:8090.
# Another WordPress (e.g. tests/e2e/compose.wp-alt.yml on :8081): DARKMODE_E2E_WP_URL,
# DARKMODE_E2E_WP_PROJECT and DARKMODE_E2E_WP_FILES (extra compose files, colon-separated).
# Another Joomla (e.g. tests/e2e/compose.joomla54.yml on :8093): DARKMODE_E2E_JOOMLA_URL,
# DARKMODE_E2E_JOOMLA_PROJECT and DARKMODE_E2E_JOOMLA_FILES, the same way.
# DARKMODE_E2E_HEADED=1 opens the browser in a visible window.
# Prerequisite: plugin built, copied and active on each CMS (see tests/e2e/README.md).
# Uses its own headless playwright-cli session and closes only that session.
# Leaves the sandbox clean: state, files and test pages are removed at the end.
#
# Usage: tests/e2e/run.sh [wordpress|joomla|all]   (default: all)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
target="${1:-all}"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="darkmode-e2e"
wp_url="${DARKMODE_E2E_WP_URL:-http://localhost:8080}"
wp_compose=(docker compose -p "${DARKMODE_E2E_WP_PROJECT:-yootheme-lab}" -f "$root/../page-builder/sandbox/docker-compose.yml")
if [[ -n "${DARKMODE_E2E_WP_FILES:-}" ]]; then
    IFS=: read -r -a wp_files <<<"$DARKMODE_E2E_WP_FILES"
    for f in "${wp_files[@]}"; do
        [[ "$f" = /* ]] || f="$root/$f"
        wp_compose+=(-f "$f")
    done
fi
j_url="${DARKMODE_E2E_JOOMLA_URL:-http://localhost:8090}"
j_compose=(docker compose -p "${DARKMODE_E2E_JOOMLA_PROJECT:-yootheme-lab}" -f "$root/../page-builder/sandbox/docker-compose.yml")
if [[ -n "${DARKMODE_E2E_JOOMLA_FILES:-}" ]]; then
    IFS=: read -r -a j_files <<<"$DARKMODE_E2E_JOOMLA_FILES"
    for f in "${j_files[@]}"; do
        [[ "$f" = /* ]] || f="$root/$f"
        j_compose+=(-f "$f")
    done
fi
work="$(mktemp -d)"
failed=0

container() {
    local cid
    if [[ "$1" == wordpress ]]; then cid="$("${wp_compose[@]}" ps -q "$1")"; else cid="$("${j_compose[@]}" ps -q "$1")"; fi
    if [[ -z "$cid" ]]; then
        echo "e2e: sandbox $1 container is not running" >&2
        exit 2
    fi
    echo "$cid"
}

# WordPress fixtures run through wp-cli (it only shares /var/www/html with the wordpress container).
wp_fixture() {
    docker cp "$root/tests/e2e/fixtures.php" "$wp_cid":/var/www/html/darkmode-fixtures.php
    "${wp_compose[@]}" --profile tools run --rm -T wp-cli wp eval-file /var/www/html/darkmode-fixtures.php "$1" 2>/dev/null | tail -1
    docker exec "$wp_cid" rm -f /var/www/html/darkmode-fixtures.php
}

# Joomla fixtures are plain PHP with mysqli inside the joomla container.
joomla_fixture() {
    docker cp "$root/tests/e2e/joomla-fixtures.php" "$j_cid":/tmp/darkmode-fixtures.php
    docker exec "$j_cid" php /tmp/darkmode-fixtures.php "$1" | tail -1
    docker exec "$j_cid" rm -f /tmp/darkmode-fixtures.php
}

# shellcheck disable=SC2329 # invoked by the EXIT trap below
cleanup() {
    rm -rf "$work"
    (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)
    if [[ -n "${wp_cid:-}" ]]; then wp_fixture cleanup >/dev/null || true; fi
    if [[ -n "${j_cid:-}" ]]; then joomla_fixture cleanup >/dev/null || true; fi
}
trap cleanup EXIT

# run <checks.js> <label> <sed-expr...>: fills placeholders, prints PASS/FAIL lines, counts failures.
run() {
    local file="$1" label="$2"
    shift 2
    local code="$work/$label.js"
    sed "$@" "$root/tests/e2e/$file" >"$code"
    taskset -c 0-7 "$cli" -s="$session" --raw run-code --filename="$code" >"$work/out"
    # shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
    node -e '
      const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
      let results;
      try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
      catch { console.error("e2e: unexpected output:\n" + raw.slice(0, 1500)); process.exit(2); }
      let failed = 0;
      for (const r of results) {
        if (!r.pass) failed++;
        console.log(`${r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
      }
      console.log(`${results.length - failed}/${results.length} passed (${process.argv[2]})\n`);
      process.exit(failed ? 1 : 0);
    ' "$work/out" "$label" || failed=1
}

json_field() { node -e 'process.stdout.write(String(JSON.parse(process.argv[1])[process.argv[2]] ?? ""))' "$1" "$2"; }

# sed_value <text>: escapes text for the replacement side of s#…#…# (& means "the match" there).
sed_value() {
    local v="${1//\\/\\\\}"
    v="${v//&/\\&}"
    printf '%s' "${v//#/\\#}"
}

# axe-core comes from this repository's own lockfile (npm ci); the browser checks inject it.
axe="$root/node_modules/axe-core/axe.min.js"
if [[ ! -f "$axe" ]]; then
    echo "e2e: $axe missing, run: npm ci" >&2
    exit 2
fi

# The nearest .playwright/ scopes the session to this repository (never shared with other projects).
mkdir -p "$root/.playwright"
cd "$root"
headed=()
[[ "${DARKMODE_E2E_HEADED:-}" == 1 ]] && headed=(--headed)
taskset -c 0-7 "$cli" -s="$session" open "${headed[@]}" about:blank >/dev/null

if [[ "$target" == wordpress || "$target" == all ]]; then
    wp_cid="$(container wordpress)"
    wp_toggle='/?pagename=darkmode-e2e-toggle'
    wp_fixture reset >/dev/null
    run admin.e2e.js wordpress-admin -e "s#TOGGLE_URL#${wp_toggle}#" -e "s#'http://localhost:8080'#'${wp_url}'#"
    wp_fixture synthetic >/dev/null
    run front.e2e.js wordpress-front -e "s#TOGGLE_URL#${wp_toggle}#" -e "s#'http://localhost:8080'#'${wp_url}'#" -e "s#AXE_PATH#$(sed_value "$axe")#"
    run builder.e2e.js wordpress-builder -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture lightweight >/dev/null
    run lightweight.e2e.js wordpress-lightweight -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture reset >/dev/null
    run customizer.e2e.js wordpress-customizer -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture reset >/dev/null
    run generate.e2e.js wordpress-generate -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture lowcontrast >/dev/null
    run contrast.e2e.js wordpress-contrast -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture darkimages >/dev/null
    run darkimages.e2e.js wordpress-darkimages -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#" \
        -e "s#TOGGLE_URL#${wp_toggle}#"
    wp_fixture header >/dev/null
    run header.e2e.js wordpress-header -e "s#'CMS'#'wordpress'#" -e "s#BASE_URL#${wp_url}#"
fi

# jrun: run() for a Joomla suite; checks written for :8090 point at $j_url.
jrun() {
    local file="$1" label="$2"
    shift 2
    run "$file" "$label" "$@" -e "s#http://localhost:8090#$(sed_value "$j_url")#g"
}

if [[ "$target" == joomla || "$target" == all ]]; then
    j_cid="$(container joomla)"
    info="$(joomla_fixture reset)"
    jrun admin-joomla.e2e.js joomla-admin \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture synthetic)"
    jrun front.e2e.js joomla-front \
        -e "s#'http://localhost:8080'#'http://localhost:8090'#" \
        -e "s#AXE_PATH#$(sed_value "$axe")#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    jrun builder.e2e.js joomla-builder -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture lightweight)"
    jrun lightweight.e2e.js joomla-lightweight -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture multistyle)"
    jrun multistyle-joomla.e2e.js joomla-multistyle \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#SECOND_ID#$(json_field "$info" second_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture reset)"
    jrun customizer.e2e.js joomla-customizer -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture reset)"
    jrun generate.e2e.js joomla-generate -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture lowcontrast)"
    jrun contrast.e2e.js joomla-contrast -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#EXTENSION_ID#$(json_field "$info" extension_id)#" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    info="$(joomla_fixture darkimages)"
    jrun darkimages.e2e.js joomla-darkimages -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#" \
        -e "s#THEME_ID#$(json_field "$info" theme_id)#g" \
        -e "s#TOGGLE_URL#$(sed_value "$(json_field "$info" toggle_url)")#"
    joomla_fixture header >/dev/null
    jrun header.e2e.js joomla-header -e "s#'CMS'#'joomla'#" -e "s#BASE_URL#${j_url}#"
fi

exit "$failed"
