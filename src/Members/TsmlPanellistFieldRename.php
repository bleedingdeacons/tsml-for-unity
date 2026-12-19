<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Moves members' stored mentor fields to their panellist names.
 *
 * Panellists were called mentors until Unity 2.503. ACF stores a value under
 * its field's name, so renaming the two fields leaves what was already saved
 * behind under the old one, and every panellist would stop being one.
 *
 * Runs once, on the first request after the renamed field group is imported.
 * Not before: until then the edit form still reads and writes the old names.
 */
final class TsmlPanellistFieldRename
{
    /** Set once the values have been moved. */
    public const DONE_OPTION = 'tsml_unity_panellist_fields_renamed';

    private const FIELD_GROUP = 'service-layout-group_';

    /** @var array<string, array{old: string, new: string}> By ACF field key */
    private const FIELDS = [
        TsmlMemberFields::KEY_TELEPHONE_PANELLIST => [
            'old' => self::FIELD_GROUP . 'is-telephone-mentor',
            'new' => TsmlMemberFields::FIELD_TELEPHONE_PANELLIST,
        ],
        TsmlMemberFields::KEY_ASSIGNED_PANELLIST => [
            'old' => self::FIELD_GROUP . 'telephone-mentor',
            'new' => TsmlMemberFields::FIELD_ASSIGNED_PANELLIST,
        ],
    ];

    public static function maybeRun(): void
    {
        if (get_option(self::DONE_OPTION) || !self::fieldsAreRenamed()) {
            return;
        }

        foreach (self::FIELDS as $names) {
            self::move($names['old'], $names['new']);
            // ACF's own row beside each value, naming the field's key.
            self::move('_' . $names['old'], '_' . $names['new']);
        }

        update_option(self::DONE_OPTION, '1');
    }

    private static function fieldsAreRenamed(): bool
    {
        if (!function_exists('acf_get_field')) {
            return false;
        }

        foreach (self::FIELDS as $key => $names) {
            $field = acf_get_field($key);

            if (!is_array($field) || self::FIELD_GROUP . ($field['name'] ?? '') !== $names['new']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Rename one meta key on every post that has it.
     *
     * The old value wins where both exist. Anything saved under the new name
     * before the import came from a member who had been read without the old
     * one, so it says "no" whatever the truth was.
     *
     * Uses the metadata functions because the member cache is cleared by the
     * actions they fire, and not update_post_meta(), which given a revision
     * writes to its parent.
     */
    private static function move(string $old, string $new): void
    {
        global $wpdb;

        $postIds = $wpdb->get_col(
            $wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old)
        );

        foreach ($postIds as $postId) {
            $values = get_metadata('post', (int) $postId, $old);

            // Another request moved it since the query.
            if (!is_array($values) || $values === []) {
                continue;
            }

            update_metadata('post', (int) $postId, $new, $values[0]);
            delete_metadata('post', (int) $postId, $old);
        }
    }

    private function __construct()
    {
    }
}
