<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * What was captured, persisted as one option. Immutable.
 */
final class State
{
    public function __construct(
        public readonly Scheme $base,
        public readonly int $themeId,
        public readonly string $style,
        public readonly string $capturedAt,
        public readonly string $altHash,
        public readonly string $baseHashAtCapture,
        public readonly bool $hasRtl,
    ) {}

    /** The scheme of the captured stylesheet. */
    public function alt(): Scheme
    {
        return $this->base->opposite();
    }

    /** Short hash used as the cache-busting version of the alternate sheet URL. */
    public function version(): string
    {
        return substr($this->altHash, 0, 8);
    }

    /**
     * The owner captured the style and has not yet switched the customizer back to the base style:
     * both sheets are the same, so the toggle would change nothing.
     */
    public function isSameAsBase(string $currentBaseHash): bool
    {
        return hash_equals($this->altHash, $currentBaseHash);
    }

    /**
     * The base style was saved again after the capture. The site still works; shared non-colour
     * edits (fonts, spacing) will be missing from the alternate scheme until a re-capture.
     */
    public function isStale(string $currentBaseHash): bool
    {
        return !$this->isSameAsBase($currentBaseHash) && !hash_equals($this->baseHashAtCapture, $currentBaseHash);
    }

    /** @return array<string, string|int|bool> */
    public function toArray(): array
    {
        return [
            'base' => $this->base->value,
            'theme_id' => $this->themeId,
            'style' => $this->style,
            'captured_at' => $this->capturedAt,
            'alt_hash' => $this->altHash,
            'base_hash_at_capture' => $this->baseHashAtCapture,
            'has_rtl' => $this->hasRtl,
        ];
    }

    /** Returns null for a missing or malformed option, so the plugin stays inert. */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data)) {
            return null;
        }

        $altHash = $data['alt_hash'] ?? null;
        $baseHash = $data['base_hash_at_capture'] ?? null;
        $themeId = $data['theme_id'] ?? null;

        if (!is_string($altHash) || !preg_match('/^[0-9a-f]{64}$/', $altHash)
            || !is_string($baseHash) || !preg_match('/^[0-9a-f]{64}$/', $baseHash)
            || !is_int($themeId)) {
            return null;
        }

        return new self(
            Scheme::fromInput($data['base'] ?? null),
            $themeId,
            is_string($data['style'] ?? null) ? $data['style'] : '',
            is_string($data['captured_at'] ?? null) ? $data['captured_at'] : '',
            $altHash,
            $baseHash,
            ($data['has_rtl'] ?? false) === true,
        );
    }
}
