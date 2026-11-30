<?php

declare(strict_types=1);

namespace TsmlForUnity\ExtendedValues;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use function delete_post_meta;
use function get_post_meta;
use function update_post_meta;
use function wp_slash;

/**
 * Unity's {@see \Unity\Core\Interfaces\KeyValueStoreInterface} on a post.
 *
 * For the models backed by a post: member, group, meeting, location, position
 * and intergroup meeting. Values live in the post's meta under
 * {@see ExtendedValueMeta}, read and written on every call, so they are not
 * part of the immutable snapshot and survive `with()` and the object caches
 * unchanged.
 */
trait PostMetaExtendedValues
{
    abstract public function getId(): int;

    public function getUnityExtendedValue(string $key): ?string
    {
        return ExtendedValueMeta::read(get_post_meta($this->getId(), ExtendedValueMeta::metaKey($key), true));
    }

    public function setUnityExtendedValue(string $key, string $value): void
    {
        // update_post_meta() unslashes what it is given; slash first so a
        // backslash in the value survives the round trip.
        update_post_meta($this->getId(), ExtendedValueMeta::metaKey($key), wp_slash($value));
    }

    public function deleteUnityExtendedValue(string $key): void
    {
        delete_post_meta($this->getId(), ExtendedValueMeta::metaKey($key));
    }

    /** @return array<string, string> */
    public function allUnityExtendedValues(): array
    {
        return ExtendedValueMeta::collect(get_post_meta($this->getId()));
    }
}
