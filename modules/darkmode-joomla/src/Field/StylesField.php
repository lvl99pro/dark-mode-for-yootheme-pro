<?php

declare(strict_types=1);

namespace DarkMode\Joomla\Field;

use DarkMode\ContrastView;
use DarkMode\InvalidSheet;
use DarkMode\Joomla\Admin;
use DarkMode\Joomla\JoomlaPlatform;
use DarkMode\Scheme;
use DarkMode\State;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Uri\Uri;

/**
 * Plugin options field: one row per YOOtheme template style with its capture status and
 * Capture / Remove buttons. The buttons submit the options form (which carries Joomla's CSRF
 * token) to com_ajax via `formaction`; the plugin's onAjaxDarkmode handles them.
 */
final class StylesField extends FormField
{
    /** @var string */
    protected $type = 'Styles';

    protected function getInput(): string
    {
        $platform = new JoomlaPlatform();
        $store = $platform->store();
        $action = self::e(Uri::base() . 'index.php?option=com_ajax&plugin=darkmode&group=system&format=raw');
        $styles = Admin::styles();

        if (!$styles) {
            return '<div class="alert alert-info">No YOOtheme Pro template style found.</div>';
        }

        $html = '<p>Quickest way: in the YOOtheme customizer of a template style, pick the alternate style (for example a dark style) in Style, then open <strong>Settings &gt; Dark Mode</strong> and click Capture. Nothing is saved as your site style.</p>'
            . '<p>Or from here: open the customizer, pick or design the alternate style and save it. Then click <strong>Capture</strong> here, and switch the customizer back to your main style and save it.</p>'
            . '<table class="table" data-darkmode-styles><thead><tr><th scope="col">Template style</th><th scope="col">Status</th><th scope="col">Main style is</th><th scope="col"></th></tr></thead><tbody>';

        // Contrast check, on demand (&darkmode_contrast=<style id>): a read-only report under the table.
        $contrastId = (int) Uri::getInstance()->getVar('darkmode_contrast', 0);
        $contrast = '';

        foreach ($styles as $id => $title) {
            $state = $platform->state($id);
            $baseHash = $store->currentBaseHash($id);
            // First view after the switch-back: remember which main style the capture belongs to.
            if ($state && $baseHash !== null && ($paired = $state->pairWith($baseHash))) {
                $platform->saveState($state = $paired);
            }
            $captured = $state && $store->has($state);

            $status = $captured && $state->isGenerated()
                ? sprintf('%s scheme generated automatically on %s.', self::e(ucfirst($state->alt()->value)), self::e($state->capturedAt))
                : ($captured
                ? sprintf('%s scheme captured%s on %s.', self::e(ucfirst($state->alt()->value)), $state->style !== '' ? ' from ' . self::e($state->style) : '', self::e($state->capturedAt))
                : 'No alternate scheme captured.');
            if ($captured && $baseHash !== null && $state->isSameAsBase($baseHash)) {
                $status .= '<br><span class="text-warning">The main style is still the captured one: switch the customizer back and save.</span>';
            } elseif ($captured && $baseHash !== null && $state->isStale($baseHash) && $state->isGenerated()) {
                $status .= '<br><span class="text-warning">The main style was saved again after the scheme was generated: click "Generate again" so it follows the new colours.</span>';
            } elseif ($captured && $baseHash !== null && $state->isStale($baseHash)) {
                $status .= $state->lightweight
                    ? '<br><span class="text-warning">The main style was saved again after the lightweight sheet was built: click "Rebuild lightweight". Re-capture if shared fonts or spacing changed.</span>'
                    : '<br><span class="text-warning">The main style was saved again after the capture; re-capture if shared fonts or spacing changed.</span>';
            }
            if ($captured && $store->usesDiff($state)) {
                $status .= sprintf('<br>Lightweight mode: on (%s KB before compression).', number_format((int) filesize($store->diffPath($id)) / 1024, 1));
            } elseif ($captured && $state->lightweight) {
                $status .= '<br><span class="text-warning">The lightweight sheet is missing on disk: the full sheet is served. Rebuild it.</span>';
            }

            $options = '';
            foreach (Scheme::cases() as $scheme) {
                $options .= sprintf(
                    '<option value="%s"%s>%s</option>',
                    $scheme->value,
                    ($state->base ?? Scheme::Light) === $scheme ? ' selected' : '',
                    $scheme === Scheme::Light ? 'light (captured = dark mode)' : 'dark (captured = light mode)',
                );
            }

            $buttons = sprintf(
                '<button type="submit" class="btn btn-primary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="capture:%d">Capture current style</button>',
                $action,
                $id,
            );
            $buttons .= sprintf(
                ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="generate:%d" title="Build the opposite scheme from this style: every colour keeps its contrast on the opposite background.">%s</button>',
                $action,
                $id,
                $captured && $state->isGenerated() ? 'Generate again' : 'Generate automatically',
            );
            if ($captured && $baseHash !== null && !$state->isSameAsBase($baseHash)) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="lightweight:%d" title="Load only the colour changes (about 5–15 KB gzip instead of about 45 KB). Inverse sections can differ slightly.">%s</button>',
                    $action,
                    $id,
                    $state->lightweight ? 'Rebuild lightweight' : 'Use lightweight mode',
                );
            }
            if ($captured && $state->lightweight) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="full:%d">Use the full sheet</button>',
                    $action,
                    $id,
                );
            }
            if ($captured && $baseHash !== null && !$state->isSameAsBase($baseHash)) {
                $uri = clone Uri::getInstance();
                $uri->setVar('darkmode_contrast', (string) $id);
                $uri->setFragment('darkmode-contrast');
                $buttons .= sprintf(' <a class="btn btn-secondary btn-sm" data-darkmode-contrast-run href="%s">Check contrast</a>', self::e($uri->toString()));
                if ($contrastId === $id) {
                    $contrast = self::contrast($platform, $state, $title);
                }
            }
            if ($captured) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-danger btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="remove:%d">Remove</button>',
                    $action,
                    $id,
                );
            }

            $html .= sprintf(
                '<tr data-style="%1$d"><th scope="row">%2$s <span class="text-muted">(id %1$d)</span></th><td>%3$s</td><td><select class="form-select form-select-sm" name="darkmode_base[%1$d]" aria-label="Main style scheme">%4$s</select></td><td>%5$s</td></tr>',
                $id,
                self::e($title),
                $status,
                $options,
                $buttons,
            );
        }

        return $html . '</tbody></table>' . $contrast;
    }

    private static function contrast(JoomlaPlatform $platform, State $state, string $title): string
    {
        $html = '<div id="darkmode-contrast" data-darkmode-contrast-style="' . $state->themeId . '"><h3>' . self::e(sprintf('Contrast check: %s', $title)) . '</h3>';
        try {
            $check = $platform->store()->contrast($state);
            $platform->log('INFO', 'contrast_checked', ['theme_id' => $state->themeId, 'pairs' => $check['total']]);

            return $html . ContrastView::html($check, $state->alt(), 'table table-sm') . '</div>';
        } catch (InvalidSheet $e) {
            $platform->log('WARN', 'contrast_rejected', ['theme_id' => $state->themeId, 'reason' => $e->getMessage()]);

            return $html . '<div class="alert alert-warning">' . self::e($e->getMessage()) . '</div></div>';
        }
    }

    protected function getLabel(): string
    {
        return '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
