<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\InvalidSheet;
use DarkMode\Platform;
use DarkMode\Scheme;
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
            $this->redirect('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            $this->log('ERROR', 'capture_failed', ['theme_id' => $themeId, 'reason' => $e->getMessage()]);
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
        $notice = isset($_GET['darkmode']) ? sanitize_key(wp_unslash($_GET['darkmode'])) : '';
        $error = (string) get_transient($this->errorKey());
        delete_transient($this->errorKey());
        $post = esc_url(admin_url('admin-post.php'));

        echo '<div class="wrap"><h1>' . esc_html__('Dark Mode', 'darkmode') . '</h1>';

        if ($notice === 'captured') {
            $this->notice('success', __('Alternate scheme captured. Now switch the customizer back to your main style and save it.', 'darkmode'));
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
            } elseif ($baseHash !== null && $state->isStale($baseHash)) {
                $this->notice('warning', __('Your main style was saved again after the capture. The site still works; re-capture if you changed fonts or spacing that the alternate scheme should share.', 'darkmode'));
            }
        }

        echo '<h2>' . esc_html__('Capture', 'darkmode') . '</h2><ol>'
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
