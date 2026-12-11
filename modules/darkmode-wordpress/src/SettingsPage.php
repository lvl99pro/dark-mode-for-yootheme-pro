<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\ContrastView;
use DarkMode\InvalidSheet;
use DarkMode\Platform;
use DarkMode\Scheme;
use DarkMode\State;
use YOOtheme\Config;

/**
 * Appearance → Dark Mode. Captures the style YOOtheme currently has compiled as the alternate
 * scheme, or removes it. Form posts go through admin-post.php with a nonce and a capability check.
 */
final class SettingsPage
{
    private const SLUG = 'darkmode';
    private const CAPABILITY = 'edit_theme_options';

    public function __construct(
        private readonly Config $config,
        private readonly Platform $platform,
    ) {}

    public function addMenu(): void
    {
        add_theme_page(
            __('Dark Mode', 'darkmode'),
            __('Dark Mode', 'darkmode'),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
        );
    }

    public function capture(): void
    {
        $this->guard('darkmode_capture');

        $themeId = (int) $this->config->get('theme.id');
        $base = Scheme::fromInput(isset($_POST['base']) ? sanitize_key(wp_unslash($_POST['base'])) : null);
        $style = (string) $this->config->get('~theme.style', '');

        try {
            $state = $this->platform->store()->capture($themeId, $base, $style, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->log('INFO', 'captured', ['theme_id' => $themeId, 'style' => $style, 'base' => $base->value, 'alt_hash' => $state->version()]);
            $this->redirect('captured');
        } catch (InvalidSheet $e) {
            $this->log('WARN', 'capture_rejected', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            $this->log('ERROR', 'capture_failed', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        }
    }

    /** Automatic variant: the opposite scheme generated from the main style (no second style needed). */
    public function generate(): void
    {
        $this->guard('darkmode_generate');

        $themeId = (int) $this->config->get('theme.id');

        try {
            $state = $this->platform->store()->generate($themeId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->log('INFO', 'generated', ['theme_id' => $themeId, 'base' => $state->base->value, 'alt_hash' => $state->version()]);
            $this->redirect('generated');
        } catch (InvalidSheet $e) {
            $this->log('WARN', 'generate_rejected', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            $this->log('ERROR', 'generate_failed', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        }
    }

    /** Lightweight mode on (build or rebuild the colour diff) or off (back to the full sheet). */
    public function lightweight(): void
    {
        $this->guard('darkmode_lightweight');

        $themeId = (int) $this->config->get('theme.id');
        $state = $this->platform->state($themeId);
        $on = isset($_POST['mode']) && sanitize_key(wp_unslash($_POST['mode'])) === 'diff';
        if (!$state) {
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', __('Capture an alternate scheme first.', 'darkmode'));
        }

        $store = $this->platform->store();
        try {
            $state = $on ? $store->buildDiff($state) : $store->dropDiff($state);
            $this->platform->saveState($state);
            $this->log('INFO', $on ? 'lightweight_built' : 'lightweight_off', ['theme_id' => $themeId, 'version' => $state->version()]);
            $this->redirect($on ? 'lightweight' : 'full');
        } catch (InvalidSheet $e) {
            $this->log('WARN', 'lightweight_rejected', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            $this->log('ERROR', 'lightweight_failed', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
            // nosemgrep: php.symfony.security.audit.symfony-non-literal-redirect.symfony-non-literal-redirect -- notice code, fixed admin URL
            $this->redirect('error', $e->getMessage());
        }
    }

    public function remove(): void
    {
        $this->guard('darkmode_remove');

        $themeId = (int) $this->config->get('theme.id');
        $this->platform->store()->clear($themeId);
        $this->platform->clearState($themeId);
        $this->log('INFO', 'removed', ['theme_id' => $themeId]);
        $this->redirect('removed');
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }

        $themeId = (int) $this->config->get('theme.id');
        $state = $this->platform->state($themeId);
        $store = $this->platform->store();
        $baseHash = $store->currentBaseHash($themeId);
        // First view after the switch-back: remember which main style the capture belongs to.
        if ($state && $baseHash !== null && ($paired = $state->pairWith($baseHash))) {
            $this->platform->saveState($state = $paired);
        }
        $notice = isset($_GET['darkmode']) ? sanitize_key(wp_unslash($_GET['darkmode'])) : '';
        $error = (string) get_transient($this->errorKey());
        delete_transient($this->errorKey());
        $post = esc_url(admin_url('admin-post.php'));

        echo '<div class="wrap"><h1>' . esc_html__('Dark Mode', 'darkmode') . '</h1>';

        if ($notice === 'captured') {
            $this->notice('success', __('Alternate scheme captured. Now switch the customizer back to your main style and save it.', 'darkmode'));
        } elseif ($notice === 'generated') {
            $this->notice('success', __('Alternate scheme generated from your main style. Check it on the site; you can replace it any time by capturing a designed style.', 'darkmode'));
        } elseif ($notice === 'lightweight') {
            $this->notice('success', __('Lightweight mode is on: the site now loads only the colour changes.', 'darkmode'));
        } elseif ($notice === 'full') {
            $this->notice('success', __('Lightweight mode is off: the site loads the full alternate sheet.', 'darkmode'));
        } elseif ($notice === 'removed') {
            $this->notice('success', __('Alternate scheme removed.', 'darkmode'));
        } elseif ($notice === 'error') {
            $this->notice('error', $error !== '' ? $error : __('Capture failed.', 'darkmode'));
        }

        if (!$state || !$store->has($state)) {
            echo '<p><strong>' . esc_html__('No alternate scheme captured yet.', 'darkmode') . '</strong></p>';
        } else {
            printf(
                '<p>' . esc_html__('%1$s scheme captured from style %2$s on %3$s.', 'darkmode') . '</p>',
                '<strong>' . esc_html(ucfirst($state->alt()->value)) . '</strong>',
                '<code>' . esc_html($state->style) . '</code>',
                esc_html($state->capturedAt),
            );

            if ($baseHash !== null && $state->isSameAsBase($baseHash)) {
                $this->notice('warning', __('Your main style is still the captured one: switch the customizer back to your main style and save it. Until then both schemes look the same.', 'darkmode'));
            } elseif ($baseHash !== null && $state->isStale($baseHash) && $state->isGenerated()) {
                $this->notice('warning', __('Your main style was saved again after the scheme was generated: click "Generate again" so it follows the new colours.', 'darkmode'));
            } elseif ($baseHash !== null && $state->isStale($baseHash)) {
                $this->notice('warning', $state->lightweight
                    ? __('Your main style was saved again after the lightweight sheet was built: click "Rebuild lightweight sheet". Re-capture if you also changed fonts or spacing that the alternate scheme should share.', 'darkmode')
                    : __('Your main style was saved again after the capture. The site still works; re-capture if you changed fonts or spacing that the alternate scheme should share.', 'darkmode'));
            }

            $this->renderLightweight($state, $post, $baseHash !== null && !$state->isSameAsBase($baseHash));
            if ($baseHash !== null && !$state->isSameAsBase($baseHash)) {
                $this->renderContrast($state);
            }
        }

        echo '<h2>' . esc_html__('Automatic', 'darkmode') . '</h2><p>'
            . esc_html__('No second style? Generate the opposite scheme from your main style: every colour keeps its contrast, on the opposite background. You can replace it later by capturing a designed style.', 'darkmode')
            . '</p><form method="post" action="' . $post . '">';
        wp_nonce_field('darkmode_generate');
        echo '<input type="hidden" name="action" value="darkmode_generate">';
        submit_button($state?->isGenerated() ? __('Generate again', 'darkmode') : __('Generate automatically', 'darkmode'), 'secondary', 'submit', false, ['data-darkmode-generate' => '']);
        echo '</form>';

        echo '<h2>' . esc_html__('Capture', 'darkmode') . '</h2>'
            . '<p>' . esc_html__('Quickest way: in the customizer, pick the alternate style in Style, then open Settings > Dark Mode and click Capture. Nothing is saved as your site style.', 'darkmode') . '</p>'
            . '<p>' . esc_html__('Or from this page:', 'darkmode') . '</p><ol>'
            . '<li>' . esc_html__('Open the customizer, pick or design the alternate style (for example a dark style), and save it.', 'darkmode') . '</li>'
            . '<li>' . esc_html__('Come back here and click "Capture current style".', 'darkmode') . '</li>'
            . '<li>' . esc_html__('Switch the customizer back to your main style and save it.', 'darkmode') . '</li></ol>';

        echo '<form method="post" action="' . $post . '">';
        wp_nonce_field('darkmode_capture');
        echo '<input type="hidden" name="action" value="darkmode_capture">'
            . '<p><label for="darkmode-base">' . esc_html__('Your main style is', 'darkmode') . '</label> '
            . '<select id="darkmode-base" name="base">';
        foreach (Scheme::cases() as $scheme) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($scheme->value),
                selected(($state->base ?? Scheme::Light) === $scheme, true, false),
                esc_html($scheme === Scheme::Light ? __('light (captured style becomes dark mode)', 'darkmode') : __('dark (captured style becomes light mode)', 'darkmode')),
            );
        }
        echo '</select></p>';
        submit_button(__('Capture current style', 'darkmode'), 'primary', 'submit', false);
        echo '</form>';

        if ($state) {
            echo '<form method="post" action="' . $post . '" style="margin-top:2em">';
            wp_nonce_field('darkmode_remove');
            echo '<input type="hidden" name="action" value="darkmode_remove">';
            submit_button(__('Remove alternate scheme', 'darkmode'), 'delete', 'submit', false);
            echo '</form>';
        }

        echo '</div>';
    }

    /** Contrast check, on demand (?contrast=1): a read-only report, no state change. */
    private function renderContrast(State $state): void
    {
        echo '<h2 id="darkmode-contrast">' . esc_html__('Contrast check', 'darkmode') . '</h2><p>'
            . esc_html__('Lists the text colours that are harder to read in the alternate scheme than in your main style.', 'darkmode') . '</p>';

        if (($_GET['contrast'] ?? '') !== '1') {
            echo '<p><a class="button" data-darkmode-contrast-run href="' . esc_url(admin_url('themes.php?page=darkmode&contrast=1#darkmode-contrast')) . '">'
                . esc_html__('Check contrast', 'darkmode') . '</a></p>';

            return;
        }

        try {
            $check = $this->platform->store()->contrast($state);
            $this->log('INFO', 'contrast_checked', ['theme_id' => $state->themeId, 'pairs' => $check['total']]);
            echo ContrastView::html($check, $state->alt(), 'widefat striped');
        } catch (InvalidSheet $e) {
            $this->log('WARN', 'contrast_rejected', ['theme_id' => $state->themeId, 'reason' => $e->getMessage()]);
            $this->notice('error', $e->getMessage());
        }
    }

    private function renderLightweight(State $state, string $post, bool $switchedBack): void
    {
        $store = $this->platform->store();
        echo '<h2>' . esc_html__('Lightweight mode', 'darkmode') . '</h2><p>'
            . esc_html__('Load only the colour changes (about 5–15 KB gzip) instead of the full alternate sheet (about 45 KB). Known limit: inverse sections (primary or secondary backgrounds) can differ slightly from the full sheet.', 'darkmode')
            . '</p>';

        if ($store->usesDiff($state)) {
            $size = (int) filesize($store->diffPath($state->themeId));
            printf('<p><strong>%s</strong> %s</p>', esc_html__('On.', 'darkmode'), esc_html(sprintf(__('Lightweight sheet: %s KB before compression.', 'darkmode'), number_format($size / 1024, 1))));
        } elseif ($state->lightweight) {
            $this->notice('warning', __('The lightweight sheet is missing on disk: the full sheet is served. Rebuild it.', 'darkmode'));
        }

        echo '<form method="post" action="' . $post . '">';
        wp_nonce_field('darkmode_lightweight');
        echo '<input type="hidden" name="action" value="darkmode_lightweight">';
        if (!$switchedBack) {
            echo '<p class="description">' . esc_html__('Available once your main style is active again.', 'darkmode') . '</p>';
        } else {
            printf('<button class="button button-primary" name="mode" value="diff">%s</button> ', esc_html($state->lightweight ? __('Rebuild lightweight sheet', 'darkmode') : __('Use lightweight mode', 'darkmode')));
        }
        if ($state->lightweight) {
            printf('<button class="button" name="mode" value="full">%s</button>', esc_html__('Use the full sheet', 'darkmode'));
        }
        echo '</form>';
    }

    private function guard(string $action): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to do this.', 'darkmode'), 403);
        }

        check_admin_referer($action);
    }

    private function redirect(string $notice, string $error = ''): never
    {
        if ($error !== '') {
            // Kept server-side for one page view, so no message text travels in the URL.
            set_transient($this->errorKey(), $error, 60);
        }

        wp_safe_redirect(add_query_arg(['page' => self::SLUG, 'darkmode' => $notice], admin_url('themes.php')));
        exit;
    }

    private function errorKey(): string
    {
        return 'darkmode_error_' . get_current_user_id();
    }

    private function notice(string $type, string $message): void
    {
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($type), esc_html($message));
    }

    /** @param array<string, scalar|null> $fields */
    private function log(string $level, string $event, array $fields): void
    {
        error_log((string) json_encode(['plugin' => 'darkmode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES));
    }
}
