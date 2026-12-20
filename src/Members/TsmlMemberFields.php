<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\ExtendedValues\ExtendedValueMeta;

/**
 * Field Constants for TSML Member
 *
 * Contains all field constants used for member data
 */
final class TsmlMemberFields
{
    public const POST_TYPE = 'intergroup-member';

    public const FIELD_ANONYMOUS_NAME = 'about-layout-group_anonymous-name';
    public const FIELD_MOBILE_PHONE = 'about-layout-group_mobile-phone';
    public const FIELD_SHOW_ANONYMOUS_NAME = 'about-layout-group_show-anonymous-name';
    public const FIELD_SHOW_MEMBER_PROFILE = 'about-layout-group_show-member-profile';
    public const FIELD_ANONYMOUS_PROFILE = 'about-layout-group_anonymous-profile';
    public const FIELD_INTERGROUP_POSITION = 'service-layout-group_intergroup-position';
    public const FIELD_INTERGROUP_POSITION_ROTATION = 'service-layout-group_intergroup-position-rotation';
    public const FIELD_HOME_GROUP = 'home-layout-group_home-group';
    public const FIELD_HOMEGROUP_GSR = 'home-layout-group_homegroup-gsr';
    public const FIELD_TWELFTH_STEPPER = 'home-layout-group_is-twelfth-stepper';
    public const FIELD_TELEPHONE_RESPONDER = 'service-layout-group_is-telephone-responder';
    public const FIELD_RESPONDER_CERTIFICATION = 'service-layout-group_responder-certification';
    /** Whether the member is a panellist: a Yes/No checkbox, not a true/false field. */
    public const FIELD_TELEPHONE_PANELLIST = 'service-layout-group_is-telephone-panellist';
    /** The member's own panellist, labelled "Assigned Panellist" in the admin. */
    public const FIELD_ASSIGNED_PANELLIST = 'service-layout-group_telephone-panellist';
    public const FIELD_AREA = 'home-layout-group_member-area';
    public const FIELD_ACCEPTS = 'home-layout-group_member-accepts';
    public const FIELD_MEETING_PO = 'home-layout-group_meeting_po';
    public const FIELD_PERSONAL_EMAIL = 'about-layout-group_personal-email';
    public const FIELD_VERIFIED = 'about-layout-group_is-verified';
    public const FIELD_MOBILE_NUMBER = 'about-layout-group_mobile-number';
    public const FIELD_LANDLINE_NUMBER = 'about-layout-group_landline-number';
    public const FIELD_HAS_TRANSPORT = 'service-layout-group_has-transport';
    public const FIELD_AVAILABILITY = 'service-layout-group_availability';
    public const FIELD_PREFERRED_CONTACT = 'service-layout-group_responder-preferred-contact';

    public const FIELD_GDPR_ACCEPTED = 'gdpr-compliance-group_gdpr_accepted';
    public const FIELD_GDPR_ACCEPTED_AT = 'gdpr-compliance-group_gdpr_accepted_at';
    public const FIELD_GDPR_ACCEPTANCE_VERSION = 'gdpr-compliance-group_gdpr_acceptance_version';
    public const FIELD_GDPR_ACCEPTANCE_METHOD = 'gdpr-compliance-group_gdpr_acceptance_method';
    public const FIELD_GDPR_ACCEPTANCE_STATEMENT = 'gdpr-compliance-group_gdpr_acceptance_statement';

    public const KEY_PERSONAL_EMAIL = 'field_67d0eabc277cb';
    public const KEY_VERIFIED = 'field_6b36a1c0d4e7f';
    public const KEY_MOBILE_NUMBER = 'field_67d0eaea7cdea';
    public const KEY_LANDLINE_NUMBER = 'field_6a9d9c807e60f';
    public const KEY_HAS_TRANSPORT = 'field_6b36f2a91c3d5';
    public const KEY_AVAILABILITY = 'field_6b36f2c47e8b2';
    public const KEY_PREFERRED_CONTACT = 'field_6a9d9cca03a8b';

    public const KEY_TWELFTH_STEPPER = 'field_6a01f55ebbad1';
    public const KEY_TELEPHONE_RESPONDER = 'field_6a0b8f2fa3e88';
    public const KEY_RESPONDER_CERTIFICATION = 'field_6a5a5d9e7dcec';
    public const KEY_TELEPHONE_PANELLIST = 'field_6b1ef0a4b6b2b';
    public const KEY_ASSIGNED_PANELLIST = 'field_6b1ef1fc51902';
    public const KEY_AREA = 'field_6a01f07243661';
    public const KEY_ACCEPTS = 'field_6a01f2aff213e';

    public const KEY_GDPR_ACCEPTED = 'field_69efda5e524ed';
    public const KEY_GDPR_ACCEPTED_AT = 'field_69efda79524ee';
    public const KEY_GDPR_ACCEPTANCE_VERSION = 'field_69efdacd524ef';
    public const KEY_GDPR_ACCEPTANCE_METHOD = 'field_69efdaf0524f0';
    public const KEY_GDPR_ACCEPTANCE_STATEMENT = 'field_69efdb05524f1';

    /**
     * Post meta prefix for a member's Unity extended values.
     *
     * The key follows it verbatim, case kept: `AppleUserId` is stored as
     * `unity_kv_AppleUserId`. Not an ACF field, so the ACF admin screen and
     * Reconcile never see it.
     */
    public const EXTENDED_VALUE_META_PREFIX = ExtendedValueMeta::PREFIX;

    /**
     * Whether a stored {@see self::FIELD_TELEPHONE_PANELLIST} value says yes.
     *
     * The field is a Yes/No radio rather than a true/false field, so an ordinary
     * (bool) cast would read 'no' as true. It was a checkbox until Unity 2.506,
     * which stored the list of ticked values; that is read too, until
     * {@see TsmlPanellistRadioValues} has converted it.
     *
     * Says only what was chosen. Whether the member *is* a panellist also takes
     * a current certification; see {@see \Unity\Members\TelephonePanellist}.
     *
     * @param mixed $value Raw value as returned by get_field()
     */
    public static function isMarkedPanellist(mixed $value): bool
    {
        return in_array('yes', (array) ($value ?: []), true);
    }

    /**
     * Whether a stored {@see self::FIELD_VERIFIED} value says yes.
     *
     * Nothing stored is yes: that is a member saved before the field existed,
     * and reading it as no would shut everybody out of Link and Monitor. Only
     * a stored no counts as one.
     *
     * @param mixed $value Raw value as returned by get_field(); null when none
     */
    public static function isVerified(mixed $value): bool
    {
        return $value === null || (bool) $value;
    }

    private function __construct()
    {
    }
}
