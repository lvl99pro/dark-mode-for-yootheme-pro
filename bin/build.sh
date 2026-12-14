#!/usr/bin/env bash
# Builds installable packages into dist/: darkmode-wordpress-<version>.zip and
# darkmode-joomla-<version>.zip, plus the Joomla update feed darkmode-joomla-update.xml. Replaces the Starter Plugin's Taskfile (no go-task needed).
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

# update_xml: the Joomla update feed for this version (manifest <updateservers>). Attach it to the
# GitHub release, so ".../releases/latest/download/darkmode-joomla-update.xml" always names the
# newest. Platform and PHP minimums match build/joomla/script.php (the installer also refuses Joomla
# below 5.4.12 / 6.2.2, which the feed cannot express).
update_xml() {
    local zip="darkmode-joomla-$version.zip"
    local sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat >"$dist/darkmode-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Dark Mode for YOOtheme Pro</name>
        <description>Dark Mode for YOOtheme Pro $version</description>
        <element>darkmode</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">https://github.com/lvl99pro/dark-mode-for-yootheme-pro/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">https://github.com/lvl99pro/dark-mode-for-yootheme-pro/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.\d)"/>
        <php_minimum>8.3</php_minimum>
    </update>
</updates>
XML
    echo "build: $dist/darkmode-joomla-update.xml"
}

case "$target" in
    wordpress) stage wordpress darkmode darkmode-wordpress ;;
    joomla)
        stage joomla darkmode darkmode-joomla
        update_xml
        ;;
    all)
        stage wordpress darkmode darkmode-wordpress
        stage joomla darkmode darkmode-joomla
        update_xml
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac

# Checksums of this version's packages, for whoever downloads them.
(cd "$dist" && sha256sum darkmode-*-"$version".zip >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
