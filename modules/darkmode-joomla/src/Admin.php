<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\InvalidSheet;
use DarkMode\Scheme;
use Joomla\CMS\Factory;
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
     * @param string $action "capture:<id>", "generate:<id>", "remove:<id>", "lightweight:<id>" or "full:<id>"
     * @param mixed $base the submitted base scheme for that style
     * @return array{0: string, 1: string} [message type, message]
     */
    public function handle(string $action, mixed $base): array
    {
        if (!preg_match('/^(capture|generate|remove|lightweight|full):(\d+)$/', $action, $m)) {
            return ['error', 'Unknown action.'];
        }

        $id = (int) $m[2];
        $styles = self::styles();
        if (!isset($styles[$id])) {
            return ['error', 'Not a YOOtheme Pro template style.'];
        }

        if ($m[1] === 'remove') {
            try {
                $this->platform->store()->clear($id);
                $this->platform->clearState($id);
            } catch (\RuntimeException $e) {
                $this->platform->log('ERROR', 'remove_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

                return ['error', $e->getMessage()];
            }
            $this->platform->log('INFO', 'removed', ['theme_id' => $id]);

            return ['message', sprintf('Alternate scheme removed from "%s".', $styles[$id])];
        }

        if ($m[1] === 'lightweight' || $m[1] === 'full') {
            return $this->lightweight($id, $styles[$id], $m[1] === 'lightweight');
        }

        if ($m[1] === 'generate') {
            return $this->generate($id, $styles[$id]);
        }

        $scheme = Scheme::fromInput($base);

        try {
            $state = $this->platform->store()->capture($id, $scheme, $styles[$id], new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->platform->log('INFO', 'captured', ['theme_id' => $id, 'base' => $scheme->value, 'alt_hash' => $state->version()]);

            return ['message', sprintf('%s scheme captured for "%s". Now switch the customizer back to your main style and save it.', ucfirst($state->alt()->value), $styles[$id])];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'capture_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'capture_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        }
    }

    /**
     * Automatic variant: the opposite scheme generated from the style's own compiled sheet.
     *
     * @return array{0: string, 1: string}
     */
    private function generate(int $id, string $title): array
    {
        try {
            $state = $this->platform->store()->generate($id, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->platform->saveState($state);
            $this->platform->log('INFO', 'generated', ['theme_id' => $id, 'base' => $state->base->value, 'alt_hash' => $state->version()]);

            return ['message', sprintf('%s scheme generated from "%s". Check it on the site; capture a designed style any time to replace it.', ucfirst($state->alt()->value), $title)];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'generate_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'generate_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        }
    }

    /**
     * Lightweight mode on (build or rebuild the colour diff) or off (back to the full sheet).
     *
     * @return array{0: string, 1: string}
     */
    private function lightweight(int $id, string $title, bool $on): array
    {
        $state = $this->platform->state($id);
        if (!$state) {
            return ['error', sprintf('Capture an alternate scheme for "%s" first.', $title)];
        }

        $store = $this->platform->store();
        try {
            $state = $on ? $store->buildDiff($state) : $store->dropDiff($state);
            $this->platform->saveState($state);
            $this->platform->log('INFO', $on ? 'lightweight_built' : 'lightweight_off', ['theme_id' => $id, 'version' => $state->version()]);

            return ['message', $on
                ? sprintf('Lightweight mode is on for "%s": the site now loads only the colour changes.', $title)
                : sprintf('Lightweight mode is off for "%s": the site loads the full alternate sheet.', $title)];
        } catch (InvalidSheet $e) {
            $this->platform->log('WARN', 'lightweight_rejected', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        } catch (\RuntimeException $e) {
            $this->platform->log('ERROR', 'lightweight_failed', ['theme_id' => $id, 'reason' => $e->getMessage()]);

            return ['error', $e->getMessage()];
        }
    }
}
