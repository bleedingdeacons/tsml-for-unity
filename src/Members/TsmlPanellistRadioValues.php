<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Converts members' stored panellist values from a checkbox's to a radio's.
 *
 * The field was a Yes/No checkbox until Unity 2.506, and stored a list. No was
 * ticked to begin with, so a panellist could have both. ACF's radio field uses
 * the last value of a list, which would turn ['yes', 'no'] into No, and shows
 * the first choice, Yes, for an empty one.
 *
 * Runs once, on the first request after the radio field is imported. Not
 * before: until then the edit form still saves lists.
 */
final class TsmlPanellistRadioValues
{
    /** Set once the values have been converted. */
    public const DONE_OPTION = 'tsml_unity_panellist_radio_values';

    public static function maybeRun(): void
    {
        if (get_option(self::DONE_OPTION) || !self::fieldIsRadio()) {
            return;
        }

        global $wpdb;

        $key = TsmlMemberFields::FIELD_TELEPHONE_PANELLIST;
        $postIds = $wpdb->get_col(
            $wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $key)
        );

        foreach ($postIds as $postId) {
            $values = get_metadata('post', (int) $postId, $key);

            // Deleted by another request since the query.
            if (!is_array($values) || $values === []) {
                continue;
            }

            // Not update_post_meta(), which given a revision writes to its parent.
            update_metadata(
                'post',
                (int) $postId,
                $key,
                TsmlMemberFields::isMarkedPanellist($values[0]) ? 'yes' : 'no'
            );
        }

        update_option(self::DONE_OPTION, '1');
    }

    private static function fieldIsRadio(): bool
    {
        if (!function_exists('acf_get_field')) {
            return false;
        }

        $field = acf_get_field(TsmlMemberFields::KEY_TELEPHONE_PANELLIST);

        return is_array($field) && ($field['type'] ?? '') === 'radio';
    }

    private function __construct()
    {
    }
}
