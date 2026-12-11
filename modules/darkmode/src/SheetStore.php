<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Copies YOOtheme's compiled stylesheet into the plugin's own directory as the alternate scheme.
 * Capture is a copy, not a compile: YOOtheme's customizer already compiled the sheet.
 *
 * File names are fixed (theme.{id}.alt.css / theme.{id}.alt.rtl.css); no user input reaches a path.
 */
final class SheetStore
{
    public function __construct(
        private readonly string $themeCssDir,
        private readonly string $storeDir,
        private readonly string $storeUrl,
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
        SheetValidator::validate($css);

        $rtlPath = $this->basePath($themeId, true);
        $rtl = is_file($rtlPath) ? $this->read($rtlPath) : null;
        if ($rtl !== null) {
            SheetValidator::validate($rtl);
        }

        $this->ensureDir();
        $this->writeAtomic($this->altPath($themeId), $css);
        if ($rtl !== null) {
            $this->writeAtomic($this->altPath($themeId, true), $rtl);
        } elseif (is_file($this->altPath($themeId, true))) {
            unlink($this->altPath($themeId, true));
        }

        $hash = hash('sha256', $css);

        return new State(
            $base,
            $themeId,
            $style,
            $now->format(DATE_ATOM),
            $hash,
            // At capture time the base sheet IS the captured one; the owner switches the
            // customizer back afterwards. isSameAsBase() reports that pending step.
            $hash,
            $rtl !== null,
        );
    }

    /** Removes the captured files (used by "Remove alternate scheme" and on uninstall). */
    public function clear(int $themeId): void
    {
        foreach ([false, true] as $rtl) {
            $path = $this->altPath($themeId, $rtl);
            if (is_file($path)) {
                unlink($path);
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
            throw new InvalidSheet(sprintf('No compiled YOOtheme stylesheet at %s. Save a style in the customizer first.', basename($path)));
        }

        $css = file_get_contents($path);
        if ($css === false) {
            throw new InvalidSheet(sprintf('Unable to read %s.', basename($path)));
        }

        return $css;
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->storeDir) && !mkdir($this->storeDir, 0o755, true) && !is_dir($this->storeDir)) {
            throw new \RuntimeException(sprintf('Unable to create directory %s.', $this->storeDir));
        }
    }

    /** Write to a temporary file, then rename: a visitor never gets a half-written sheet. */
    private function writeAtomic(string $path, string $contents): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (file_put_contents($tmp, $contents) !== strlen($contents)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Unable to write %s.', basename($path)));
        }

        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Unable to move %s into place.', basename($path)));
        }
    }
}
