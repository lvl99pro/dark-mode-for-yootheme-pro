#!/usr/bin/env bash
# Builds installable packages into dist/: yoolab-dark-mode-for-yootheme-pro-wordpress-<version>.zip and
# yoolab-dark-mode-for-yootheme-pro-joomla-<version>.zip, plus the Joomla update feed
# yoolab-dark-mode-for-yootheme-pro-joomla-update.xml and its copy under the old name
# darkmode-joomla-update.xml (see update_xml). Replaces the Starter Plugin's Taskfile (no go-task needed).
# The WordPress zip installs into its wordpress.org slug folder (yoolab-dark-mode-for-yootheme-pro;
# "darkmode" up to 0.9.0, "dark-mode-for-yootheme-pro" in 0.10.x); the Joomla one into
# plugins/system/darkmode.
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, 0.0.0-dev)
set -euo pipefail

# Release file names start with the project slug (up to 0.11.1 they started with "darkmode-").
name=yoolab-dark-mode-for-yootheme-pro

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
    [[ "$cms" == wordpress ]] && folder=yoolab-dark-mode-for-yootheme-pro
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
    [[ "$cms" == joomla ]] && relabel_gpl "$dir"
    [[ "$cms" == wordpress ]] && wordpress_guards "$dir"

    (cd "$dist/$cms" && rm -f "$dist/$name-$cms-$version.zip" && zip -qr "$dist/$name-$cms-$version.zip" "$folder")
    echo "build: $dist/$name-$cms-$version.zip"
}

# relabel_gpl <dir>: the Joomla package is distributed under GPL-2.0-or-later, because the Joomla
# Extensions Directory lists GPL extensions only (error codes LC4, PH1, PH3/XM1). The source stays
# MIT, which allows redistribution under the GPL. GPL text (LICENSE.txt, from build/joomla/) instead
# of the MIT LICENSE, a GPL notice in every PHP file we wrote (vendor/ is Composer's autoloader, MIT,
# shipped with its own licence), the manifest <license> tag, and a NOTICE that says so.
relabel_gpl() {
    local dir="$1"
    local notice='/**\n * Yoolab Dark Mode for YOOtheme Pro\n *\n * @copyright (C) 2026 Yoolab Dark Mode for YOOtheme Pro contributors\n * @license   GNU General Public License version 2 or later; see LICENSE.txt\n */'
    local guard='^\\?defined\(.?_JEXEC.?\) or (die|exit);'
    rm "$dir/LICENSE"
    while IFS= read -r -d '' file; do
        [[ "$(head -c 5 "$file")" == '<?php' ]] || { echo "build: $file does not start with <?php" >&2; exit 1; }
        sed -i "1s|^<?php\$|<?php\n$notice|" "$file"
        # JED rule PH2: a _JEXEC guard near the top of every PHP file. After the namespace (or the
        # declare) line, because both must stay the file's first statements.
        if ! grep -qE "$guard" "$file"; then
            local after='^ \*/$'
            if grep -q '^namespace [^;]*;$' "$file"; then after='^namespace [^;]*;$'
            elif grep -q '^declare(strict_types=1);$' "$file"; then after='^declare(strict_types=1);$'
            fi
            sed -i "0,\\|$after|s||&\n\n\\\\defined('_JEXEC') or die;|" "$file"
        fi
        grep -qE "$guard" "$file" || { echo "build: no _JEXEC guard in $file" >&2; exit 1; }
        grep -q '@license   GNU General Public License' "$file" || { echo "build: no GPL notice in $file" >&2; exit 1; }
    done < <(find "$dir" -path "$dir/vendor" -prune -o -name '*.php' -print0)
    sed -i 's|<license>MIT</license>|<license>GNU General Public License version 2 or later; see LICENSE.txt</license>|' "$dir/darkmode.xml"
    grep -q '<license>GNU General Public License' "$dir/darkmode.xml" || { echo "build: manifest licence not relabelled" >&2; exit 1; }
    {
        echo 'Yoolab Dark Mode for YOOtheme Pro (Joomla package)'
        echo 'This package is distributed under the GNU General Public License, version 2 or later (see'
        echo 'LICENSE.txt). Its source code is also available under the MIT License at'
        echo 'https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro.'
        echo
        echo 'vendor/composer: the Composer autoloader (https://getcomposer.org), MIT License, see'
        echo 'vendor/composer/LICENSE.'
        echo
        sed -n '/^Third-party material/,$p' "$root/NOTICE"
    } >"$dir/NOTICE"
}

# wordpress_guards <dir>: the shared files guard direct access for both CMSs
# (`if (!defined('ABSPATH')) { defined('_JEXEC') || exit; }`), a form the wordpress.org review tools do
# not recognise. The WordPress package gets the plain `defined('ABSPATH') || exit;`. Every PHP file
# that runs code when loaded (all but class files in src/ and Composer's vendor/) must then carry an
# ABSPATH guard, or uninstall.php's WP_UNINSTALL_PLUGIN one.
wordpress_guards() {
    local dir="$1"
    while IFS= read -r -d '' file; do
        perl -0pi -e "s/if \(!defined\('ABSPATH'\)\) \{\n    defined\('_JEXEC'\) \|\| exit;\n\}/defined('ABSPATH') || exit;/" "$file"
        grep -q '_JEXEC' "$file" && { echo "build: Joomla guard left in $file" >&2; exit 1; }
        grep -qE "^defined\('(ABSPATH|WP_UNINSTALL_PLUGIN)'\) \|\| exit(\(\))?;" "$file" \
            || { echo "build: no ABSPATH guard in $file" >&2; exit 1; }
    done < <(find "$dir" \( -path "$dir/vendor" -o -path '*/src' \) -prune -o -name '*.php' -print0)
}

# update_xml: the Joomla update feed for this version (manifest <updateservers>). Attach it to the
# GitHub release, so ".../releases/latest/download/<feed>" always names the
# newest. Platform and PHP minimums match build/joomla/script.php (the installer also refuses Joomla
# below 5.4.12 / 6.2.2, which the feed cannot express).
update_xml() {
    local zip="$name-joomla-$version.zip"
    local sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat >"$dist/$name-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Yoolab Dark Mode for YOOtheme Pro</name>
        <description>Yoolab Dark Mode for YOOtheme Pro $version</description>
        <element>darkmode</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.\d)"/>
        <php_minimum>8.3</php_minimum>
    </update>
</updates>
XML
    # Sites installed up to 0.11.1 read the feed under its old name: attach this copy to every release.
    cp "$dist/$name-joomla-update.xml" "$dist/darkmode-joomla-update.xml"
    echo "build: $dist/$name-joomla-update.xml (+ copy darkmode-joomla-update.xml)"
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
(cd "$dist" && sha256sum "$name"-*-"$version".zip >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
