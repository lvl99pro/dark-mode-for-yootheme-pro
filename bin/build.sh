#!/usr/bin/env bash
# Builds installable packages into dist/: darkmode-wordpress-<version>.zip and
# darkmode-joomla-<version>.zip. Replaces the Starter Plugin's Taskfile (no go-task needed).
# The WordPress zip installs into its wordpress.org slug folder (dark-mode-for-yootheme-pro; up to
# 0.9.0 it was "darkmode"); the Joomla one into plugins/system/darkmode.
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, 0.0.0-dev)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
dist="$root/dist"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

# stage <cms> <module-glob...>: copies the plugin files and installs the runtime autoloader.
stage() {
    local cms="$1"
    shift
    local folder=darkmode
    [[ "$cms" == wordpress ]] && folder=dark-mode-for-yootheme-pro
    local dir="$dist/$cms/$folder"

    rm -rf "$dir"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
    # Entry files (may include folders, e.g. Joomla's services/ and src/), with placeholders filled.
    cp -R "$root/build/$cms/." "$dir/"
    while IFS= read -r -d '' file; do
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$(date -u +%Y-%m-%d)/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' --include='*.txt' || true)

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    (cd "$dir" && taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    # WordPress.org reviewers expect the composer.json that built vendor/ to ship with it.
    [[ "$cms" == wordpress ]] || rm "$dir/composer.json" "$dir/composer.lock"

    (cd "$dist/$cms" && rm -f "$dist/darkmode-$cms-$version.zip" && zip -qr "$dist/darkmode-$cms-$version.zip" "$folder")
    echo "build: $dist/darkmode-$cms-$version.zip"
}

case "$target" in
    wordpress) stage wordpress darkmode darkmode-wordpress ;;
    joomla) stage joomla darkmode darkmode-joomla ;;
    all)
        stage wordpress darkmode darkmode-wordpress
        stage joomla darkmode darkmode-joomla
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac

# Checksums of this version's packages, for whoever downloads them.
(cd "$dist" && sha256sum darkmode-*-"$version".zip >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
