<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Level threshold for the WordPress log (Joomla routes events through its own logger, whose
 * configuration already decides what is written). ERROR = an admin must act, WARN = degraded but
 * recovered, INFO = a business event (capture, removal, migration).
 *
 * Default: WARN and above; INFO too while WP_DEBUG is on. Override with the constant
 * YOOLAB_DARKMODE_LOG_LEVEL = 'ERROR' | 'WARN' | 'INFO' | 'OFF' in wp-config.php.
 */
final class LogLevel
{
    private const RANK = ['INFO' => 1, 'WARN' => 2, 'ERROR' => 3];

    public static function allows(string $level, ?string $configured, bool $debug): bool
    {
        $minimum = strtoupper(trim((string) $configured));
        if ($minimum === 'OFF') {
            return false;
        }
        if (!isset(self::RANK[$minimum])) {
            $minimum = $debug ? 'INFO' : 'WARN';
        }

        return (self::RANK[strtoupper($level)] ?? self::RANK['INFO']) >= self::RANK[$minimum];
    }
}
