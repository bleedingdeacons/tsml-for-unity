<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * A custom table holding one attendance register.
 *
 * Creates it on activation and upgrades it through dbDelta(). A subclass gives
 * the table's name, its columns and keys, and the version that says when those
 * have changed.
 */
abstract class AbstractAttendanceTable
{
    /** Raise this whenever schema() changes, or no existing site gets it. */
    public const DB_VERSION = '';

    /** The option holding the version a site has installed. */
    public const DB_VERSION_OPTION = '';

    /** The table's name, without the WordPress prefix. */
    public const TABLE_NAME = '';

    /**
     * The columns and keys, as they go between the brackets of CREATE TABLE.
     *
     * dbDelta() reads this itself and is strict: one definition to a line, and
     * two spaces after PRIMARY KEY.
     */
    abstract protected static function schema(): string;

    /**
     * The full table name, prefix included.
     *
     * @internal For this plugin's repositories and factories. Everything else
     *           goes through Unity's AttendanceRepository.
     */
    final public static function getTableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . static::TABLE_NAME;
    }

    /**
     * Create the table, or bring it up to schema().
     *
     * Safe to call on every activation, because dbDelta() only adds what is
     * missing.
     */
    final public static function createTable(): void
    {
        global $wpdb;

        $table = static::getTableName();
        $schema = static::schema();
        $charsetCollate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$table} (\n{$schema}\n) {$charsetCollate};");

        update_option(static::DB_VERSION_OPTION, static::DB_VERSION);
    }

    /** Drop the table and forget its version, for a clean uninstall. */
    final public static function dropTable(): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names cannot be parameterised with prepare(); esc_sql used as defence-in-depth
        $wpdb->query("DROP TABLE IF EXISTS `" . esc_sql(static::getTableName()) . "`");

        delete_option(static::DB_VERSION_OPTION);
    }

    /** Create or upgrade the table when the installed version is not this one. */
    final public static function maybeUpgrade(): void
    {
        if (get_option(static::DB_VERSION_OPTION) !== static::DB_VERSION) {
            static::createTable();
        }
    }
}
