<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Copies YOOtheme's compiled stylesheet into the plugin's own directory as the alternate scheme.
 * Capture is a copy, not a compile: YOOtheme's customizer already compiled the sheet.
 *
 * File names are fixed (theme.{id}.alt[.rtl].css, and theme.{id}.alt.diff[.rtl].css for lightweight
 * mode); no user input reaches a path.
 */
final class SheetStore
{
    public function __construct(
        private readonly string $themeCssDir,
        private readonly string $storeDir,
        private readonly string $storeUrl,
        /** URL of $themeCssDir (root-relative), to rewrite the sheet's relative font and image URLs. */
        private readonly string $themeCssUrl,
    ) {}

    public function basePath(int $themeId, bool $rtl = false): string
    {
        return $this->themeCssDir . '/theme.' . $themeId . ($rtl ? '.rtl' : '') . '.css';
    }

    public function altPath(int $themeId, bool $rtl = false): string
    {
        return $this->storeDir . '/theme.' . $themeId . '.alt' . ($rtl ? '.rtl' : '') . '.css';
    }

    public function altUrl(int $themeId, bool $rtl = false): string
    {
        return rtrim($this->storeUrl, '/') . '/theme.' . $themeId . '.alt' . ($rtl ? '.rtl' : '') . '.css';
    }

    public function diffPath(int $themeId, bool $rtl = false): string
    {
        return $this->storeDir . '/theme.' . $themeId . '.alt.diff' . ($rtl ? '.rtl' : '') . '.css';
    }

    /** The sheet to link: the diff in lightweight mode (when it is on disk), else the full sheet. */
    public function sheetUrl(State $state, bool $rtl = false): string
    {
        $name = 'theme.' . $state->themeId . '.alt' . ($this->usesDiff($state) ? '.diff' : '') . ($rtl ? '.rtl' : '') . '.css';

        return rtrim($this->storeUrl, '/') . '/' . $name;
    }

    /** Lightweight mode is on and its files are present (otherwise the full sheet is served). */
    public function usesDiff(State $state): bool
    {
        return $state->lightweight
            && is_file($this->diffPath($state->themeId))
            && (!$state->hasRtl || is_file($this->diffPath($state->themeId, true)));
    }

    /**
     * Lightweight mode: diffs the current base sheet against the captured one and stores the result.
     * Needs the owner's main style to be compiled again (after the switch-back).
     *
     * @throws InvalidSheet when the base is missing, still the captured sheet, or has no colour change
     * @throws \RuntimeException when the store directory cannot be written
     */
    public function buildDiff(State $state): State
    {
        $baseHash = $this->currentBaseHash($state->themeId);
        if ($baseHash === null || $state->isSameAsBase($baseHash)) {
            throw new InvalidSheet('Switch the customizer back to your main style and save it first.');
        }

        $diffs = [];
        foreach ($state->hasRtl ? [false, true] : [false] as $rtl) {
            $base = $this->read($this->basePath($state->themeId, $rtl));
            SheetValidator::validate($base);
            // Same URL rewrite on both sides: only real changes remain, and they point to the theme.
            $diff = CssDiff::build(
                CssUrls::absolutize($base, $this->themeCssUrl),
                $this->read($this->altPath($state->themeId, $rtl)),
                $state->alt(),
            );
            if ($diff === '') {
                throw new InvalidSheet('The two styles have no colour differences.');
            }
            self::assertSmaller($diff, $this->read($this->altPath($state->themeId, $rtl)));
            $diffs[$this->diffPath($state->themeId, $rtl)] = $diff;
        }

        $this->ensureDir();
        foreach ($diffs as $path => $diff) {
            $this->writeAtomic($path, $diff);
        }

        return $state->with(baseHash: $baseHash, lightweight: true);
    }

    /**
     * The diff is loaded on top of the base sheet, so it only helps when it travels lighter than the
     * full alternate sheet. Compared gzip-compressed, as servers send CSS (each selector gains a
     * scope prefix, so the raw diff can be the bigger one while still transferring far less).
     *
     * @throws InvalidSheet
     */
    private static function assertSmaller(string $diff, string $alt): void
    {
        if (strlen($diff) > SheetValidator::MAX_BYTES) {
            throw new InvalidSheet('The lightweight sheet would be too large: keep the full alternate sheet.');
        }
        if (function_exists('gzencode') && strlen((string) gzencode($diff, 6)) >= strlen((string) gzencode($alt, 6))) {
            throw new InvalidSheet('The lightweight sheet would not be smaller than the full alternate sheet: keep the full sheet.');
        }
    }

    /** Back to the full alternate sheet: removes the diff files. */
    public function dropDiff(State $state): State
    {
        $this->removeDiffs($state->themeId);

        return $state->with(lightweight: false);
    }

    /** SHA-256 of the current base sheet, or null when YOOtheme has not compiled one yet. */
    public function currentBaseHash(int $themeId): ?string
    {
        $path = $this->basePath($themeId);

        return is_file($path) ? (hash_file('sha256', $path) ?: null) : null;
    }

    /**
     * Captures the stylesheet YOOtheme currently has compiled for $themeId.
     *
     * @throws InvalidSheet when the source is missing or not a YOOtheme sheet
     * @throws \RuntimeException when the store directory cannot be written
     */
    public function capture(int $themeId, Scheme $base, string $style, \DateTimeImmutable $now): State
    {
        $css = $this->read($this->basePath($themeId));
        $rtlPath = $this->basePath($themeId, true);
        $rtl = is_file($rtlPath) ? $this->read($rtlPath) : null;

        // At capture time the base sheet IS the captured one; the owner switches the customizer
        // back afterwards. isSameAsBase() reports that pending step, pairWith() records the result.
        return $this->write($themeId, $base, $style, $css, $rtl, null, $now);
    }

    /**
     * Captures a sheet compiled in the customizer and never saved as the site's style (v2: the
     * "Capture" button in the customizer). The base sheet on disk is the owner's main style, so
     * the capture is paired at once: no switch-back step.
     *
     * @throws InvalidSheet when a sheet is not a YOOtheme sheet
     * @throws \RuntimeException when the store directory cannot be written
     */
    public function captureCompiled(int $themeId, Scheme $base, string $style, string $css, ?string $rtl, \DateTimeImmutable $now): State
    {
        return $this->write($themeId, $base, $style, $css, $rtl, $this->currentBaseHash($themeId), $now);
    }

    /**
     * Generates the alternate scheme from the main style on disk (automatic variant, ColorRemap):
     * a light main style gets a dark scheme, a dark one a light scheme. Paired at once.
     *
     * @throws InvalidSheet when the main sheet is missing or not a YOOtheme sheet
     * @throws \RuntimeException when the store directory cannot be written
     */
    public function generate(int $themeId, \DateTimeImmutable $now): State
    {
        $css = $this->read($this->basePath($themeId));
        SheetValidator::validate($css);
        $rtlPath = $this->basePath($themeId, true);
        $rtl = is_file($rtlPath) ? $this->read($rtlPath) : null;
        $base = ColorRemap::isLight($css) ? Scheme::Light : Scheme::Dark;

        return $this->write(
            $themeId,
            $base,
            State::GENERATED,
            ColorRemap::remap($css)['css'],
            $rtl === null ? null : ColorRemap::remap($rtl)['css'],
            hash('sha256', $css),
            $now,
        );
    }

    /**
     * Contrast check: the colour pairs the alternate sheet makes worse than the main one.
     *
     * @return array{groups: list<array{fg: string, bg: string, ratio: float, main: float|null, min: float, kind: string, count: int, examples: list<string>}>, total: int}
     *
     * @throws InvalidSheet when a sheet is missing, or the main style on disk is still the captured one
     */
    public function contrast(State $state, int $limit = 20): array
    {
        $main = $this->read($this->basePath($state->themeId));
        $alt = $this->read($this->altPath($state->themeId));
        if ($main === $alt || $state->isSameAsBase(hash('sha256', $main))) {
            throw new InvalidSheet('The main style is still the captured one: switch the customizer back to your main style and save it first.');
        }

        return ContrastReport::check($main, $alt, $limit);
    }

    private function write(int $themeId, Scheme $base, string $style, string $css, ?string $rtl, ?string $baseHash, \DateTimeImmutable $now): State
    {
        SheetValidator::validate($css);
        SheetValidator::validateLocalFonts($css);
        if ($rtl !== null) {
            SheetValidator::validate($rtl);
            SheetValidator::validateLocalFonts($rtl);
        }

        $this->ensureDir();
        $this->removeDiffs($themeId); // built from the previous capture; lightweight mode starts off
        // The hash stays the one of the original sheet (isSameAsBase compares against it).
        $this->writeAtomic($this->altPath($themeId), CssUrls::absolutize($css, $this->themeCssUrl));
        if ($rtl !== null) {
            $this->writeAtomic($this->altPath($themeId, true), CssUrls::absolutize($rtl, $this->themeCssUrl));
        } elseif (is_file($this->altPath($themeId, true))) {
            // nosemgrep: php.lang.security.unlink-use.unlink-use -- int id + fixed name in the plugin's own directory
            unlink($this->altPath($themeId, true)); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CMS-neutral core shared with Joomla; fixed file in the plugin's own upload dir
        }

        $hash = hash('sha256', $css);

        return new State($base, $themeId, $style, $now->format(DATE_ATOM), $hash, $baseHash ?? $hash, $rtl !== null);
    }

    /** Removes the captured files (used by "Remove alternate scheme" and on uninstall). */
    public function clear(int $themeId): void
    {
        foreach ([false, true] as $rtl) {
            $path = $this->altPath($themeId, $rtl);
            if (is_file($path)) {
                // nosemgrep: php.lang.security.unlink-use.unlink-use -- int id + fixed name in the plugin's own directory
                unlink($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CMS-neutral core shared with Joomla; fixed file in the plugin's own upload dir
            }
        }
        $this->removeDiffs($themeId);
    }

    private function removeDiffs(int $themeId): void
    {
        foreach ([false, true] as $rtl) {
            $path = $this->diffPath($themeId, $rtl);
            if (is_file($path)) {
                // nosemgrep: php.lang.security.unlink-use.unlink-use -- int id + fixed name in the plugin's own directory
                unlink($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CMS-neutral core shared with Joomla; fixed file in the plugin's own upload dir
            }
        }
    }

    /** True when the files referenced by $state are present on disk. */
    public function has(State $state): bool
    {
        return is_file($this->altPath($state->themeId))
            && (!$state->hasRtl || is_file($this->altPath($state->themeId, true)));
    }

    private function read(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidSheet(sprintf('No compiled YOOtheme stylesheet at %s. Save a style in the customizer first.', basename($path))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }

        $css = file_get_contents($path);
        if ($css === false) {
            throw new InvalidSheet(sprintf('Unable to read %s.', basename($path))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }

        return $css;
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->storeDir) && !mkdir($this->storeDir, 0o755, true) && !is_dir($this->storeDir)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- CMS-neutral core shared with Joomla; the plugin's own upload dir
            throw new \RuntimeException(sprintf('Unable to create the %s folder: check that the uploads (WordPress) or images (Joomla) folder is writable.', basename($this->storeDir))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }
    }

    /** Write to a temporary file, then rename: a visitor never gets a half-written sheet. */
    private function writeAtomic(string $path, string $contents): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (file_put_contents($tmp, $contents) !== strlen($contents)) {
            // nosemgrep: php.lang.security.unlink-use.unlink-use -- int id + fixed name in the plugin's own directory
            @unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CMS-neutral core shared with Joomla; fixed file in the plugin's own upload dir
            throw new \RuntimeException(sprintf('Unable to write %s.', basename($path))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }

        if (!rename($tmp, $path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace: visitors never load a half-written sheet; WP_Filesystem::move() is not atomic
            // nosemgrep: php.lang.security.unlink-use.unlink-use -- int id + fixed name in the plugin's own directory
            @unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CMS-neutral core shared with Joomla; fixed file in the plugin's own upload dir
            throw new \RuntimeException(sprintf('Unable to move %s into place.', basename($path))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }
    }
}
