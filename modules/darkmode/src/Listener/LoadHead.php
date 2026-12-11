<?php

declare(strict_types=1);

namespace DarkMode\Listener;

use DarkMode\Assets;
use DarkMode\HeadTags;
use DarkMode\Platform;
use DarkMode\Runtime;
use YOOtheme\Config;
use YOOtheme\Metadata;

/**
 * Runs on YOOtheme's `theme.head` event after YOOtheme's own LoadThemeHead (priority -10), which
 * registers the compiled theme sheet as metadata `style:theme`. Re-setting that entry keeps its
 * position in the head; the alternate sheet and the inline script are appended after it.
 */
final class LoadHead
{
    public function __construct(
        private readonly Config $config,
        private readonly Metadata $metadata,
        private readonly Platform $platform,
    ) {}

    public function handle(): void
    {
        // The customizer previews the style being edited: never swap it there.
        if ($this->config->get('app.isCustomizer')) {
            return;
        }

        $state = Runtime::activeState($this->platform, (int) $this->config->get('theme.id'));
        $theme = $this->metadata->get('style:theme');
        $store = $this->platform->store();

        if (!$state || !$theme) {
            return;
        }

        $rtl = $state->hasRtl && $this->config->get('~theme.direction') === 'rtl';
        $source = file_get_contents(dirname(__DIR__, 2) . '/assets/head.js');
        if ($source === false) {
            return;
        }

        $tags = HeadTags::build(
            $state,
            $theme->getAttributes(),
            $store->sheetUrl($state, $rtl),
            HeadTags::script($source),
            ['href' => $logo = dirname(__DIR__, 2) . '/assets/logo.css', 'version' => Assets::version($logo)],
            $store->usesDiff($state),
        );

        foreach ($tags as $name => $value) {
            $this->metadata->set($name, $value);
        }
    }
}
