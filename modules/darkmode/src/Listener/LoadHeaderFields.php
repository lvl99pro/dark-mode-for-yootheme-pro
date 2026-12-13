<?php

declare(strict_types=1);

namespace DarkMode\Listener;

use DarkMode\HeaderToggle;
use YOOtheme\Config;

/**
 * `customizer.init`, after YOOtheme's LoadCustomizerData (priority 0) has loaded the Header and
 * Mobile panels: adds the "Color Scheme Toggle" position fields next to YOOtheme's social icons.
 */
final class LoadHeaderFields
{
    public function __construct(private readonly Config $config) {}

    public function handle(): void
    {
        foreach (['header' => false, 'mobile' => true] as $section => $mobile) {
            $key = "customizer.panels.{$section}.fields";
            $fields = $this->config->get($key);
            if (is_array($fields)) {
                $this->config->set($key, HeaderToggle::addFields($fields, $mobile));
            }
        }
    }
}
