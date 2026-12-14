<?php

declare(strict_types=1);

namespace TsmlForUnity\Support;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The encoding a model's name is stored in as a post title.
 *
 * Titles are written with HTML entities and read back without them, so a
 * model holds the characters somebody typed. Writing and reading have to agree
 * on the flags: if they drift, a name picks up or loses an entity each time it
 * is saved.
 */
final class PostTitle
{
    private const FLAGS = ENT_QUOTES | ENT_HTML5;
    private const CHARSET = 'UTF-8';

    private function __construct()
    {
    }

    /** A name as it is stored. */
    public static function encode(string $name): string
    {
        return htmlspecialchars($name, self::FLAGS, self::CHARSET);
    }

    /** A stored title as the name it came from. */
    public static function decode(string $title): string
    {
        return html_entity_decode($title, self::FLAGS, self::CHARSET);
    }
}
