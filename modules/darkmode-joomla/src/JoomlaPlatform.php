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

    private const ATTEMPTS = 5;

    /** @var array<string, mixed>|null decoded custom_data, loaded once per request */
    private ?array $data = null;

    /** custom_data exactly as read (the compare value of the next write) */
    private ?string $raw = null;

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
        $this->change(static function (array $states) use ($state): array {
            $states[(string) $state->themeId] = $state->toArray();

            return $states;
        });
    }

    public function clearState(int $themeId): void
    {
        $this->change(static function (array $states) use ($themeId): array {
            unset($states[(string) $themeId]);

            return $states;
        });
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
            ->where(self::row($db));
        $raw = $db->setQuery($query)->loadResult();
        $this->raw = is_string($raw) ? $raw : null;
        $decoded = $this->raw !== null && $this->raw !== '' ? json_decode($this->raw, true) : null;

        return $this->data = is_array($decoded) ? $decoded : [];
    }

    /**
     * Applies $change to the stored states with compare-and-swap: the UPDATE only matches while
     * custom_data still holds what this request read. When another admin saved in between (two
     * captures for different styles at once), it re-reads and applies the change again, so
     * neither style's state is lost.
     *
     * @param callable(array<mixed>): array<mixed> $change
     */
    private function change(callable $change): void
    {
        $db = self::db();

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $data = $this->load();
            $data['states'] = $change(is_array($data['states'] ?? null) ? $data['states'] : []);
            $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
            if ($json === $this->raw) {
                return; // nothing changed (MySQL would report 0 affected rows)
            }

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('custom_data') . ' = :json')
                ->where(self::row($db))
                ->bind(':json', $json);
            $old = $this->raw;
            if ($old === null) {
                $query->where($db->quoteName('custom_data') . ' IS NULL');
            } else {
                $query->where($db->quoteName('custom_data') . ' = :old')->bind(':old', $old);
            }
            $db->setQuery($query)->execute();

            if ($db->getAffectedRows() > 0) {
                $this->data = $data;
                $this->raw = $json;

                return;
            }

            $this->data = null; // someone else wrote first: read again and retry
        }

        $this->log('ERROR', 'state_write_conflict', ['attempts' => self::ATTEMPTS]);

        throw new \RuntimeException('Another administrator changed the Dark Mode settings at the same time. Reload the page and try again.');
    }

    /** @return list<string> the WHERE clauses that select this plugin's #__extensions row */
    private static function row(DatabaseInterface $db): array
    {
        return [
            $db->quoteName('type') . ' = ' . $db->quote('plugin'),
            $db->quoteName('folder') . ' = ' . $db->quote('system'),
            $db->quoteName('element') . ' = ' . $db->quote('darkmode'),
        ];
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
