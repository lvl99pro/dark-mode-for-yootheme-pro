<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Config;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;
use YOOtheme\Metadata;
use YOOtheme\Path;
use YOOtheme\Theme\Styler\StyleFontLoader;

/**
 * v2: capture the alternate scheme from inside the YOOtheme customizer, through public YOOtheme
 * APIs only:
 * - `customizer.init` declares a "Settings > Dark Mode" panel whose one field has the type
 *   `darkmode-capture`, rendered by `FieldDarkmodeCapture`, which assets/customizer.js registers
 *   in the customizer's field registry (window.$fields);
 * - the field posts the style being edited, compiled and minified by YOOtheme's own Styler store
 *   (LTR + RTL), to the route `darkmode/capture` (YOOtheme's default route guards: CSRF + edit
 *   rights, plus Platform::canCapture()).
 *
 * The posted style is never saved as the site's style, so the main style on disk stays the base:
 * the capture is paired at once, without the switch-back step of the settings page.
 */
final class CustomizerCapture
{
    public const PANEL = 'darkmode';

    /** Base64 of the JSON {css, rtl}: two minified sheets, each at most SheetValidator::MAX_BYTES. */
    private const MAX_UPLOAD = 6 * SheetValidator::MAX_BYTES;

    public function __construct(
        private readonly Config $config,
        private readonly Metadata $metadata,
        private readonly Platform $platform,
    ) {}

    /** `customizer.init` */
    public function handle(): void
    {
        if (!$this->platform->canCapture()) {
            return;
        }

        $this->config->set('customizer.sections.settings.fields.settings.items.' . self::PANEL, 'Dark Mode');
        $this->config->set('customizer.panels.' . self::PANEL, [
            'title' => 'Dark Mode',
            'width' => 400,
            'fields' => [
                // Display only: the component never writes a config value, so nothing is saved.
                '_darkmode_capture' => ['type' => 'darkmode-capture'],
            ],
        ]);

        $state = $this->platform->state((int) $this->config->get('theme.id'));
        $this->metadata->set('script:darkmode-customizer-data', sprintf(
            'window.darkmodeCustomizer = %s;',
            json_encode(['state' => $state === null ? null : self::summary($state)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES),
        ));
        $this->metadata->set('script:darkmode-customizer', [
            // A file path: YOOtheme turns it into the right URL.
            'src' => Path::get('../assets/customizer.js', __DIR__),
            'type' => 'module',
        ]);
    }

    /** POST darkmode/capture: files = Blob(base64(JSON {css, rtl})), base = light|dark, style = label. */
    public static function capture(Request $request, Response $response, Config $config, Platform $platform, StyleFontLoader $fonts): Response
    {
        if (!$platform->canCapture()) {
            return $response->withStatus(403)->withJson(['message' => 'Insufficient User Rights.']);
        }

        $themeId = (int) $config->get('theme.id');

        try {
            [$css, $rtl] = self::sheets($request);
            $base = Scheme::fromInput($request->getParam('base'));
            $style = self::label($request->getParam('style'));

            // Validated before the header below exists, so that header never vouches for posted CSS.
            SheetValidator::validatePosted($css);
            if ($rtl !== null) {
                SheetValidator::validatePosted($rtl);
            }

            // As YOOtheme's StyleController does on save: Google Fonts become local files.
            $header = sprintf("/* YOOtheme Pro v%s compiled on %s (captured by Dark Mode) */\n", (string) $config->get('theme.version'), gmdate(DATE_W3C));
            $css = $header . self::localFonts($fonts, $css);
            $rtl = $rtl === null ? null : $header . self::localFonts($fonts, $rtl);

            $state = $platform->store()->captureCompiled($themeId, $base, $style, $css, $rtl, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $platform->saveState($state);
        } catch (InvalidSheet $e) {
            $platform->log('WARN', 'capture_rejected', ['source' => 'customizer', 'theme_id' => $themeId, 'reason' => $e->getMessage()]);

            return $response->withStatus(400)->withJson(['message' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            $platform->log('ERROR', 'capture_failed', ['source' => 'customizer', 'theme_id' => $themeId, 'reason' => $e->getMessage()]);

            return $response->withStatus(500)->withJson(['message' => $e->getMessage()]);
        }

        $platform->log('INFO', 'captured', ['source' => 'customizer', 'theme_id' => $themeId, 'style' => $style, 'base' => $base->value, 'alt_hash' => $state->version()]);

        return $response->withJson(['state' => self::summary($state)]);
    }

    /** POST darkmode/generate: the opposite scheme generated from the saved main style (its compiled sheet on disk). */
    public static function generate(Response $response, Config $config, Platform $platform): Response
    {
        if (!$platform->canCapture()) {
            return $response->withStatus(403)->withJson(['message' => 'Insufficient User Rights.']);
        }

        $themeId = (int) $config->get('theme.id');

        try {
            $state = $platform->store()->generate($themeId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $platform->saveState($state);
        } catch (InvalidSheet $e) {
            $platform->log('WARN', 'generate_rejected', ['source' => 'customizer', 'theme_id' => $themeId, 'reason' => $e->getMessage()]);

            return $response->withStatus(400)->withJson(['message' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            $platform->log('ERROR', 'generate_failed', ['source' => 'customizer', 'theme_id' => $themeId, 'reason' => $e->getMessage()]);

            return $response->withStatus(500)->withJson(['message' => $e->getMessage()]);
        }

        $platform->log('INFO', 'generated', ['source' => 'customizer', 'theme_id' => $themeId, 'base' => $state->base->value, 'alt_hash' => $state->version()]);

        return $response->withJson(['state' => self::summary($state)]);
    }

    /** POST darkmode/contrast: read-only contrast check of the current alternate scheme. */
    public static function contrast(Response $response, Config $config, Platform $platform): Response
    {
        if (!$platform->canCapture()) {
            return $response->withStatus(403)->withJson(['message' => 'Insufficient User Rights.']);
        }

        $themeId = (int) $config->get('theme.id');
        $state = $platform->state($themeId);
        if ($state === null || !$platform->store()->has($state)) {
            return $response->withStatus(400)->withJson(['message' => 'Capture or generate an alternate scheme first.']);
        }

        try {
            $check = $platform->store()->contrast($state, 10);
        } catch (InvalidSheet $e) {
            $platform->log('WARN', 'contrast_rejected', ['source' => 'customizer', 'theme_id' => $themeId, 'reason' => $e->getMessage()]);

            return $response->withStatus(400)->withJson(['message' => $e->getMessage()]);
        }

        $platform->log('INFO', 'contrast_checked', ['source' => 'customizer', 'theme_id' => $themeId, 'pairs' => $check['total']]);

        return $response->withJson($check + ['alt' => $state->alt()->value]);
    }

    /** @return array{style: string, capturedAt: string, base: string, lightweight: bool, rtl: bool, generated: bool} */
    private static function summary(State $state): array
    {
        return [
            'style' => $state->style,
            'capturedAt' => $state->capturedAt,
            'base' => $state->base->value,
            'lightweight' => $state->lightweight,
            'rtl' => $state->hasRtl,
            'generated' => $state->isGenerated(),
        ];
    }

    /**
     * @return array{0: string, 1: ?string}
     *
     * @throws InvalidSheet
     */
    private static function sheets(Request $request): array
    {
        $upload = $request->getUploadedFile('files');
        if ($upload === null || $upload->getError() !== UPLOAD_ERR_OK || ($upload->getSize() ?? 0) > self::MAX_UPLOAD) {
            throw new InvalidSheet('No stylesheet received, or it is too large.');
        }

        $data = json_decode((string) base64_decode((string) $upload->getStream(), true), true);
        $css = is_array($data) ? ($data['css'] ?? null) : null;
        $rtl = is_array($data) ? ($data['rtl'] ?? null) : null;
        if (!is_string($css) || $css === '') {
            throw new InvalidSheet('The customizer sent no compiled stylesheet.');
        }

        return [$css, is_string($rtl) && $rtl !== '' ? $rtl : null];
    }

    /** Plain text, one line, at most 100 characters: it is shown back on the admin screens. */
    private static function label(mixed $value): string
    {
        $label = trim((string) preg_replace('/\s+/', ' ', strip_tags(is_string($value) ? $value : ''))); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- CMS-neutral core shared with Joomla

        return mb_substr($label, 0, 100);
    }

    /**
     * Unlike YOOtheme's own save, a failed download is not kept as a remote @import: the captured
     * sheet would then make every visitor's browser contact Google. The capture fails instead, and
     * the administrator can try again.
     *
     * @throws \RuntimeException
     */
    private static function localFonts(StyleFontLoader $fonts, string $css): string
    {
        $match = $fonts->parse($css);
        if ($match === []) {
            return $css;
        }
        [$import, $url] = $match;

        try {
            $local = $fonts->css($url, Path::get('~theme/css'));
        } catch (\Exception $e) {
            throw new \RuntimeException('The Google Fonts of this style could not be downloaded to your server, so nothing was captured. Try again later.', 0, $e); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the cause, not output; the message is escaped where it is printed
        }
        if ($local === null || $local === '') {
            throw new \RuntimeException('The Google Fonts of this style could not be downloaded to your server, so nothing was captured. Try again later.');
        }

        return str_replace($import, $local, $css);
    }
}
