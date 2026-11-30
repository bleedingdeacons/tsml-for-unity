<?php

declare(strict_types=1);

namespace TsmlForUnity\ExtendedValues;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use function delete_term_meta;
use function get_term_meta;
use function update_term_meta;
use function wp_slash;

/**
 * Unity's {@see \Unity\Core\Interfaces\KeyValueStoreInterface} on a term.
 *
 * For committees, which are taxonomy terms rather than posts. The same
 * storage as {@see PostMetaExtendedValues}, in term meta instead.
 */
trait TermMetaExtendedValues
{
    abstract public function getId(): int;

    public function getUnityExtendedValue(string $key): ?string
    {
        return ExtendedValueMeta::read(get_term_meta($this->getId(), ExtendedValueMeta::metaKey($key), true));
    }

    public function setUnityExtendedValue(string $key, string $value): void
    {
        // update_term_meta() unslashes what it is given, as update_post_meta()
        // does; slash first so a backslash in the value survives.
        update_term_meta($this->getId(), ExtendedValueMeta::metaKey($key), wp_slash($value));
    }

    public function deleteUnityExtendedValue(string $key): void
    {
        delete_term_meta($this->getId(), ExtendedValueMeta::metaKey($key));
    }

    /** @return array<string, string> */
    public function allUnityExtendedValues(): array
    {
        return ExtendedValueMeta::collect(get_term_meta($this->getId()));
    }
}
