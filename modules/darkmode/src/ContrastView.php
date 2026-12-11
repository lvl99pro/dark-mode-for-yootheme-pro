<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * HTML of a contrast check (SheetStore::contrast), shared by the WordPress and Joomla admin screens.
 * Every value is escaped here; the colours come from the sheet but pass through ContrastReport::hex.
 */
final class ContrastView
{
    /**
     * @param array{groups: list<array{fg: string, bg: string, ratio: float, main: float|null, min: float, kind: string, count: int, examples: list<string>}>, total: int} $check
     * @param string $tableClass CMS table classes ("widefat striped", "table")
     */
    public static function html(array $check, Scheme $alt, string $tableClass): string
    {
        $note = '<p class="description">' . self::e('Static check of the stylesheets: the pairs come from the CSS, not from your pages, so some may not appear on your site. Images, gradients and colours set on single elements are not checked.') . '</p>';

        if ($check['total'] === 0) {
            return '<p data-darkmode-contrast-ok><strong>' . self::e(sprintf('No contrast regressions: every text colour is at least as readable in the %s scheme as in your main style.', $alt->value)) . '</strong></p>' . $note;
        }

        $rows = '';
        foreach ($check['groups'] as $g) {
            $more = $g['count'] - count($g['examples']);
            $rows .= sprintf(
                '<tr data-darkmode-contrast-pair="%1$s/%2$s"><td><span style="display:inline-block;padding:2px 10px;border:1px solid #8c8f94;color:%1$s;background:%2$s">Aa</span> <code>%1$s</code> on <code>%2$s</code></td><td><strong>%3$s:1</strong> (minimum %4$s:1)</td><td>%5$s</td><td>%6$s%7$s</td></tr>',
                self::e($g['fg']),
                self::e($g['bg']),
                self::e(number_format($g['ratio'], 2)),
                self::e(rtrim(rtrim(number_format($g['min'], 1), '0'), '.')),
                $g['main'] === null ? self::e('not in the main style') : self::e(number_format($g['main'], 2) . ':1'),
                implode('<br>', array_map(fn(string $s): string => '<code>' . self::e($s) . '</code>', $g['examples'])),
                $more > 0 ? '<br>' . self::e(sprintf('and %d more', $more)) : '',
            );
        }

        $shown = count($check['groups']);

        return '<p data-darkmode-contrast-total="' . $check['total'] . '"><strong>'
            . self::e(sprintf('%d colour %s harder to read in the %s scheme than in your main style', $check['total'], $check['total'] === 1 ? 'pair is' : 'pairs are', $alt->value))
            . '</strong>' . self::e($shown < $check['total'] ? sprintf(' (lowest contrast first, %d shown).', $shown) : ' (lowest contrast first).')
            . ' ' . self::e('WCAG asks for 4.5:1, or 3:1 for headings. Adjust these colours in the alternate style, or capture another one.') . '</p>'
            . '<table class="' . self::e($tableClass) . '" data-darkmode-contrast><thead><tr><th scope="col">Text on background</th><th scope="col">Contrast</th><th scope="col">Main style</th><th scope="col">Where (CSS selectors)</th></tr></thead><tbody>'
            . $rows . '</tbody></table>' . $note;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
