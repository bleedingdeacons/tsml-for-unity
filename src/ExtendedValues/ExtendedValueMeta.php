<?php

declare(strict_types=1);

namespace TsmlForUnity\ExtendedValues;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use Unity\Core\Interfaces\KeyValueStoreInterface;
use Unity\Core\StoredValueKey;

/**
 * Where TSML keeps Unity extended values, for posts and terms alike.
 *
 * Each value is one meta row: `unity_kv_` followed by the key verbatim, case
 * kept, so `AppleUserId` is stored as `unity_kv_AppleUserId`. Not an ACF
 * field, so the ACF screens and Reconcile never see it.
 *
 * Shared by {@see PostMetaExtendedValues}, {@see TermMetaExtendedValues} and
 * every repository's `findByValue()`, so the storage format is decided once.
 */
final class ExtendedValueMeta
{
    public const PREFIX = 'unity_kv_';

    private function __construct()
    {
    }

    /**
     * The meta key a stored value key is kept under.
     *
     * @throws \InvalidArgumentException When the key is not a valid stored value key.
     */
    public static function metaKey(string $key): string
    {
        StoredValueKey::assertValid($key);

        return self::PREFIX . $key;
    }

    /**
     * The `meta_query` clause matching one stored value exactly.
     *
     * @return array{key: string, value: string, compare: string}
     * @throws \InvalidArgumentException When the key is not a valid stored value key.
     */
    public static function clause(string $key, string $value): array
    {
        return [
            'key' => self::metaKey($key),
            'value' => $value,
            'compare' => '=',
        ];
    }

    /**
     * The stored values among an object's meta, keyed by key, sorted by key.
     *
     * Takes what `get_post_meta($id)` or `get_term_meta($id)` returns: every
     * meta key, each with its values as a list. Rows that are not ours, whose
     * key is no longer valid, or whose value is empty are skipped.
     *
     * @return array<string, string>
     */
    public static function collect(mixed $meta): array
    {
        $values = [];

        foreach (is_array($meta) ? $meta : [] as $metaKey => $stored) {
            if (!is_string($metaKey) || !str_starts_with($metaKey, self::PREFIX)) {
                continue;
            }

            $key = substr($metaKey, strlen(self::PREFIX));
            // WordPress hands back every value under a key as a list.
            $value = is_array($stored) ? reset($stored) : $stored;

            if (preg_match(KeyValueStoreInterface::KEY_PATTERN, $key) === 1 && is_string($value) && $value !== '') {
                $values[$key] = $value;
            }
        }

        ksort($values, SORT_STRING);

        return $values;
    }

    /**
     * A stored value as read back from meta: a non-empty string, or null.
     */
    public static function read(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
