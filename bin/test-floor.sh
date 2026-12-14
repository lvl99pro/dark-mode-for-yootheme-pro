#!/usr/bin/env bash
# Runs the unit suite on the PHP floor (8.3). The committed lockfile is resolved for PHP 8.4
# (Pest 5 / PHPUnit 13 need 8.4), so this resolves the test tools for 8.3 (Pest 4) in a temporary
# copy and never touches composer.json or composer.lock. Releases newer than 7 days are refused
# (Composer cooldown policy).
#
# Usage: bin/test-floor.sh [php-binary]   (default: php; it must be PHP 8.3.x)
#   Docker: docker run --rm -v "$PWD":/src:ro -w /src <php-8.3-image-with-composer> bin/test-floor.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php="${1:-php}"
floor="8.3"

actual="$("$php" -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
if [[ "$actual" != "$floor" ]]; then
    echo "test-floor: needs PHP $floor, got $actual ($php)" >&2
    exit 2
fi

work="$(mktemp -d "${TMPDIR:-/tmp}/darkmode-floor.XXXXXX")"
trap 'rm -rf -- "$work"' EXIT

# The working tree (uncommitted changes included), without installed or built files.
tar -C "$root" --exclude=./vendor --exclude=./node_modules --exclude=./dist --exclude=./.git -cf - . | tar -C "$work" -xf -

cd "$work"
# shellcheck disable=SC2016 # PHP code: the variables are PHP's, not the shell's
"$php" -r '
    $file = $argv[1];
    $json = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $json["config"]["platform"]["php"] = PHP_VERSION;
    $json["config"]["policy"] = ["cooldown" => ["period" => "7 days"]];
    $json["require-dev"] = ["pestphp/pest" => "^4.0"];
    file_put_contents($file, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
' composer.json
rm -f composer.lock

composer="${COMPOSER_BIN:-$(command -v composer)}"
"$php" "$composer" update --no-interaction --no-progress --no-scripts --quiet
echo "test-floor: PHP $("$php" -r 'echo PHP_VERSION;'), Pest $("$php" "$composer" show --no-ansi pestphp/pest | sed -n 's/^versions : \* //p')"
"$php" -d error_reporting=-1 -d memory_limit=1G vendor/bin/pest --testsuite=Unit --colors=never
