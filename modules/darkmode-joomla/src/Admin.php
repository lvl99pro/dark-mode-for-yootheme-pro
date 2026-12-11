<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/**
 * Capture / remove for one YOOtheme template style, called from the plugin's com_ajax handler after
 * the caller checked the CSRF token and the user's permission.
 */
final class Admin
{
    public function __construct(private readonly JoomlaPlatform $platform) {}

    /**
     * Site template styles that run YOOtheme Pro (parent theme or a child theme "yootheme_*").
     *
     * @return array<int, string> id => title
     */
    public static function styles(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('title')])
            ->from($db->quoteName('#__template_styles'))
            ->where([
                $db->quoteName('client_id') . ' = 0',
                '(' . $db->quoteName('template') . ' = ' . $db->quote('yootheme')
                    . ' OR ' . $db->quoteName('template') . ' LIKE ' . $db->quote('yootheme\_%') . ')',
            ])
            ->order($db->quoteName('id'));

        $styles = [];
        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $styles[(int) $row->id] = (string) $row->title;
        }

        return $styles;
    }

    /** This plugin's #__extensions id (to return to its options page). */
    public static function extensionId(): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where([
                $db->quoteName('type') . ' = ' . $db->quote('plugin'),
                $db->quoteName('folder') . ' = ' . $db->quote('system'),
                $db->quoteName('element') . ' = ' . $db->quote('darkmode'),
            ]);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * @param string $action "capture:<id>" or "remove:<id>"
     * @param mixed $base the submitted base scheme for that style
     * @return array{0: string, 1: string} [message type, message]
     */
    public function handle(string $action, mixed $base): array
    {
        if (!preg_match('/^(capture|remove):(\d+)$/', $action, $m)) {
            return ['error', 'Unknown action.'];
        }

        $id = (int) $m[2];
        $styles = self::styles();
        if (!isset($styles[$id])) {
            return ['error', 'Not a YOOtheme Pro template style.'];
        }

        if ($m[1] === 'remove') {
            $this->platform->store()->clear($id);
            $this->platform->clearState($id);
            self::log(Log::INFO, 'removed', ['theme_id' => $id]);

            return ['message', sprintf('Alternate scheme removed from "%s".', $styles[$id])];
        }

        $scheme = Scheme::fromInput($base);

        try {
            $state = $this->platform->store()->capture($id, $scheme, $styles[$id], new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            self::log(Log::INFO, 'captured', ['theme_id' => $id, 'base' => $scheme->value, 'alt_hash' => $state->version()]);

            return ['message', sprintf('%s scheme captured for "%s". Now switch the customizer back to your main style and save it.', ucfirst($state->alt()->value), $styles[$id])];
        } catch (InvalidSheet $e) {
            self::log(Log::WARNING, 'capture_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        } catch (\RuntimeException $e) {
            self::log(Log::ERROR, 'capture_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        }
    }

    /** @param array<string, scalar|null> $fields */
    private static function log(int $priority, string $event, array $fields): void
    {
        Log::add((string) json_encode(['plugin' => 'darkmode', 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES), $priority, 'darkmode');
    }
}
