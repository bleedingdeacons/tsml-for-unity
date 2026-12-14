<?php

declare(strict_types=1);

namespace TsmlForUnity;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Which Unity this plugin works with, and whether it is running.
 *
 * On its own because it is asked when there is no Unity at all, and Plugin,
 * which logs through Unity, cannot be loaded then.
 */
final class UnityVersion
{
    /**
     * The oldest Unity this plugin works with.
     *
     * Everything is registered against Unity's contracts without looking for
     * them first, so raise this whenever a release starts to use something
     * Unity has only just gained.
     */
    public const MINIMUM = '2.500.0';

    /** Whether a Unity this plugin can work with is running. */
    public static function isAvailable(): bool
    {
        // Undefined when Unity is not active, or its kill switch is on.
        return self::isSupported(defined('UNITY_VERSION') ? (string) UNITY_VERSION : null);
    }

    /** @param string|null $version Null when there is no Unity */
    public static function isSupported(?string $version): bool
    {
        return $version !== null && version_compare($version, self::MINIMUM, '>=');
    }
}
