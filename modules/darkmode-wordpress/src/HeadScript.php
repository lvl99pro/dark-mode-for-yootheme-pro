<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use YOOtheme\Metadata;

/**
 * Prints the inline head script through WordPress instead of YOOtheme.
 *
 * YOOtheme's Platform::printScripts (wp_head 20) echoes inline scripts as a raw <script>, so a
 * Content-Security-Policy plugin cannot add its nonce. wp_print_inline_script_tag() runs the
 * `wp_inline_script_attributes` filter that such plugins hook. Priority 9: right after YOOtheme's
 * printStyles (8), so both theme <link> tags the script reads are already in the head.
 */
final class HeadScript
{
    public const NAME = 'script:darkmode-head';

    public function __construct(private readonly Metadata $metadata) {}

    public function print(): void
    {
        $script = $this->metadata->get(self::NAME);
        if ($script === null) {
            return;
        }

        $this->metadata->del(self::NAME);
        $js = $script->getValue();
        if (is_string($js) && $js !== '') {
            wp_print_inline_script_tag($js, ['id' => 'darkmode-head']);
        }
    }
}
