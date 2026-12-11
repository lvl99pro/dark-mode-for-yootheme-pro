<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\Platform;
use DarkMode\SheetStore;
use DarkMode\State;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

/**
 * Joomla: one state per YOOtheme template style (theme id = #__template_styles.id).
 *
 * - Captured sheets: images/darkmode/theme.{id}.alt[.rtl].css (site content: survives updates).
 * - State: this plugin's own #__extensions.custom_data as {"states": {"<id>": {...}}}. The plugin
 *   options form saves `params` only, so saving it never erases a capture.
 *
 * No YOOtheme dependency, so the admin options field can use it even where YOOtheme is not booted.
 */
final class JoomlaPlatform implements Platform
{
    private ?SheetStore $store = null;

    /** @var array<string, mixed>|null decoded custom_data, loaded once per request */
    private ?array $data = null;

    public function store(): SheetStore
    {
        return $this->store ??= new SheetStore(
            JPATH_SITE . '/templates/yootheme/css',
            JPATH_ROOT . '/images/darkmode',
            rtrim(Uri::root(), '/') . '/images/darkmode',
            Uri::root(true) . '/templates/yootheme/css',
        );
    }

    public function state(int $themeId): ?State
    {
        $states = $this->load()['states'] ?? [];

        return is_array($states) ? State::fromArray($states[(string) $themeId] ?? null) : null;
    }

    public function saveState(State $state): void
    {
        $data = $this->load();
        $states = is_array($data['states'] ?? null) ? $data['states'] : [];
        $states[(string) $state->themeId] = $state->toArray();
        $data['states'] = $states;
        $this->save($data);
    }

    public function clearState(int $themeId): void
    {
        $data = $this->load();
        if (is_array($data['states'] ?? null)) {
            unset($data['states'][(string) $themeId]);
        }
        $this->save($data);
    }

    /** Same right as the plugin's options page (DarkMode::onAjax). */
    public function canCapture(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user !== null && $user->authorise('core.admin');
    }

    public function log(string $level, string $event, array $fields = []): void
    {
        $priority = ['ERROR' => Log::ERROR, 'WARN' => Log::WARNING][$level] ?? Log::INFO;
        Log::add((string) json_encode(['plugin' => 'darkmode', 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES), $priority, 'darkmode');
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName('custom_data'))
            ->from($db->quoteName('#__extensions'))
            ->where([
                $db->quoteName('type') . ' = ' . $db->quote('plugin'),
                $db->quoteName('folder') . ' = ' . $db->quote('system'),
                $db->quoteName('element') . ' = ' . $db->quote('darkmode'),
            ]);
        $raw = $db->setQuery($query)->loadResult();
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return $this->data = is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $data */
    private function save(array $data): void
    {
        $db = self::db();
        $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('custom_data') . ' = ' . $db->quote($json))
            ->where([
                $db->quoteName('type') . ' = ' . $db->quote('plugin'),
                $db->quoteName('folder') . ' = ' . $db->quote('system'),
                $db->quoteName('element') . ' = ' . $db->quote('darkmode'),
            ]);
        $db->setQuery($query)->execute();
        $this->data = $data;
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
