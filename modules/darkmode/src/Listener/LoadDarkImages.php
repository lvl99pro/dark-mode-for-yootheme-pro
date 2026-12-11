<?php

declare(strict_types=1);

namespace DarkMode\Listener;

use DarkMode\DarkImages;
use YOOtheme\Config;
use YOOtheme\Html\HtmlElement;

/**
 * Wires DarkImages only on YOOtheme Pro >= 5.0.53 (see DarkImages::MIN_YOOTHEME).
 */
final class LoadDarkImages
{
    public function __construct(private readonly Config $config) {}

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public function type(array $type): array
    {
        return $this->enabled() ? DarkImages::addField($type) : $type;
    }

    /**
     * @param HtmlElement $element
     * @param array<string, mixed> $params
     * @param callable $next
     */
    public function image($element, $params, $next): HtmlElement
    {
        return $this->enabled() ? DarkImages::handle($element, $params, $next) : $next($element, $params);
    }

    private function enabled(): bool
    {
        return DarkImages::supported($this->config->get('theme.version'));
    }
}
