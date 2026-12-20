<?php

declare(strict_types=1);

namespace TsmlForUnity\Members;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Support\PostTitle;
use Unity\Members\Availability;
use Unity\Members\Interfaces\MemberFactory;
use Unity\Members\Interfaces\Member;
use Unity\Members\PreferredContact;
use Unity\Members\ResponderCertification;
use Unity\Members\TelephonePanellist;
use function get_field;
use function get_the_title;

/**
 * TSML Member Factory Implementation
 *
 * Factory class for creating Member objects from TSML data.
 * This implementation uses TsmlMemberFields constants for field names.
 */
class TsmlMemberFactory implements MemberFactory
{
    /**
     * Create a new Member instance from a WordPress post ID
     *
     * @param int $id WordPress post ID
     * @return Member
     */
    public function createFromSource(int $id): Member
    {
        $homeGroupId = self::firstPostId(get_field(TsmlMemberFields::FIELD_HOME_GROUP, $id));
        $intergroupPositionId = self::firstPostId(get_field(TsmlMemberFields::FIELD_INTERGROUP_POSITION, $id));

        // ACF date_picker returns d/m/Y (per the field's return_format).
        // Normalise to Y-m-d so the value is safe for DateTime parsing,
        // strcmp sorting, and comparison with WordPress date functions.
        $rawRotation = get_field(TsmlMemberFields::FIELD_INTERGROUP_POSITION_ROTATION, $id) ?? '';
        $rotation = '';
        if ($rawRotation !== '') {
            $parsed = \DateTime::createFromFormat('d/m/Y', $rawRotation);
            $rotation = $parsed ? $parsed->format('Y-m-d') : $rawRotation;
        }

        // ACF date_time_picker returns 'd/m/Y g:i a' for this field. Normalise
        // to ISO 8601 (Y-m-d H:i:s) for the same reasons as the rotation date,
        // so the GDPR acceptance timestamp can be safely sorted, compared,
        // and serialised by the REST API. Empty when never accepted.
        $rawGdprAcceptedAt = get_field(TsmlMemberFields::FIELD_GDPR_ACCEPTED_AT, $id) ?? '';
        $gdprAcceptedAt = '';
        if ($rawGdprAcceptedAt !== '') {
            $parsedAt = \DateTime::createFromFormat('d/m/Y g:i a', $rawGdprAcceptedAt);
            $gdprAcceptedAt = $parsedAt ? $parsedAt->format('Y-m-d H:i:s') : $rawGdprAcceptedAt;
        }

        // Use post_modified_gmt (UTC) rather than post_modified (site-local
        // timezone) so the REST API's formatUpdatedTimestamp is accurate.
        $post = get_post($id);
        $updated = $post ? $post->post_modified_gmt : '';

        // The landline decides the preferred contact, so read it before
        // building the member rather than inline in the argument list.
        $landlineNumber = (string) (get_field(TsmlMemberFields::FIELD_LANDLINE_NUMBER, $id) ?? '');

        // Likewise these two decide whether the member can be a panellist.
        $telephoneResponder = (bool) (get_field(TsmlMemberFields::FIELD_TELEPHONE_RESPONDER, $id) ?? false);
        // Radio field hidden by conditional logic unless the member is a
        // telephone responder, so a non-responder reads back as None.
        $responderCertification = ResponderCertification::fromAcfValue(
            get_field(TsmlMemberFields::FIELD_RESPONDER_CERTIFICATION, $id)
        );

        // Named arguments: the constructor takes 30 parameters, so a positional
        // call silently rebinds every argument after any parameter later
        // inserted into the middle of the signature. That has happened before.
        return new TsmlMember(
            id: $id,
            anonymousName: PostTitle::decode(get_field(TsmlMemberFields::FIELD_ANONYMOUS_NAME, $id) ?? ''),
            showAnonymousName: (bool) (get_field(TsmlMemberFields::FIELD_SHOW_ANONYMOUS_NAME, $id) ?? false),
            showMemberProfile: (bool) (get_field(TsmlMemberFields::FIELD_SHOW_MEMBER_PROFILE, $id) ?? false),
            anonymousProfile: get_field(TsmlMemberFields::FIELD_ANONYMOUS_PROFILE, $id) ?? '',
            intergroupPosition: $intergroupPositionId,
            intergroupPositionRotation: $rotation,
            homeGroup: $homeGroupId,
            isGSR: (bool) (get_field(TsmlMemberFields::FIELD_HOMEGROUP_GSR, $id) ?? false),
            meetingPO: get_field(TsmlMemberFields::FIELD_MEETING_PO, $id) ?? null,
            personalEmail: get_field(TsmlMemberFields::FIELD_PERSONAL_EMAIL, $id) ?? '',
            mobileNumber: get_field(TsmlMemberFields::FIELD_MOBILE_NUMBER, $id) ?? '',
            landlineNumber: $landlineNumber,
            // Radio field hidden by conditional logic unless the member has a
            // landline, so a member without one reads back as Mobile — as does
            // one whose landline was deleted after the choice was saved.
            preferredContact: PreferredContact::resolve(
                get_field(TsmlMemberFields::FIELD_PREFERRED_CONTACT, $id),
                $landlineNumber
            ),
            twelfthStepper: (bool) (get_field(TsmlMemberFields::FIELD_TWELFTH_STEPPER, $id) ?? false),
            telephoneResponder: $telephoneResponder,
            responderCertification: $responderCertification,
            // Being marked is not enough: the field keeps its "yes" when
            // conditional logic hides it, so a lapsed panellist still has one.
            telephonePanellist: TelephonePanellist::resolve(
                TsmlMemberFields::isMarkedPanellist(get_field(TsmlMemberFields::FIELD_TELEPHONE_PANELLIST, $id)),
                $telephoneResponder,
                $responderCertification
            ),
            assignedPanellist: self::firstPostId(get_field(TsmlMemberFields::FIELD_ASSIGNED_PANELLIST, $id)),
            area: (string) (get_field(TsmlMemberFields::FIELD_AREA, $id) ?? ''),
            // ACF checkbox fields return array of selected option values,
            // or null/false when nothing is selected. Normalise to a plain
            // list of strings so callers get a consistent shape.
            accepts: array_values(array_map('strval', (array) (get_field(TsmlMemberFields::FIELD_ACCEPTS, $id) ?: []))),
            gdprAccepted: (bool) (get_field(TsmlMemberFields::FIELD_GDPR_ACCEPTED, $id) ?? false),
            gdprAcceptedAt: $gdprAcceptedAt,
            gdprAcceptanceVersion: (string) (get_field(TsmlMemberFields::FIELD_GDPR_ACCEPTANCE_VERSION, $id) ?? ''),
            gdprAcceptanceMethod: (string) (get_field(TsmlMemberFields::FIELD_GDPR_ACCEPTANCE_METHOD, $id) ?? ''),
            gdprAcceptanceStatement: (string) (get_field(TsmlMemberFields::FIELD_GDPR_ACCEPTANCE_STATEMENT, $id) ?? ''),
            updated: $updated,
            verified: TsmlMemberFields::isVerified(get_field(TsmlMemberFields::FIELD_VERIFIED, $id)),
            hasTransport: (bool) (get_field(TsmlMemberFields::FIELD_HAS_TRANSPORT, $id) ?? false),
            availability: Availability::fromAcfValue(get_field(TsmlMemberFields::FIELD_AVAILABILITY, $id))
        );
    }

    /**
     * Create a new Member from raw field values
     *
     * Builds a TsmlMember directly from supplied data without reading
     * ACF fields from the database. Used by Reconcile and other importers
     * that already have the member data in hand.
     *
     * @param int    $id                          WordPress post ID
     * @param string $anonymousName               Anonymous name
     * @param bool   $showAnonymousName           Show anonymous name flag
     * @param bool   $showMemberProfile            Show profile flag
     * @param string $anonymousProfile             Profile text
     * @param int    $intergroupPosition           Position post ID
     * @param string $intergroupPositionRotation   Rotation date
     * @param int    $homeGroup                    Home group post ID
     * @param bool   $isGSR                        GSR flag
     * @param mixed  $meetingPO                    Meeting PO reference
     * @param string             $personalEmail   Personal email
     * @param string             $mobileNumber    Mobile number
     * @param string             $landlineNumber  Landline number
     * @param PreferredContact   $preferredContact Which number to ring; Mobile when there is no landline
     * @param bool               $twelfthStepper  12th-step availability flag
     * @param bool               $telephoneResponder Telephone responder availability flag
     * @param ResponderCertification $responderCertification Certification stage; None unless a responder
     * @param bool               $telephonePanellist Panellist for other telephone responders
     * @param int                $assignedPanellist  Member post ID of their own panellist, 0 if none
     * @param string             $area            Geographic area covered for 12th-step calls
     * @param array<int, string> $accepts         Forms of contact accepted for 12th-step calls
     * @param bool               $gdprAccepted    GDPR acceptance flag
     * @param string $gdprAcceptedAt               GDPR acceptance timestamp (Y-m-d H:i:s)
     * @param string $gdprAcceptanceVersion        Privacy policy version accepted
     * @param string $gdprAcceptanceMethod         How acceptance was captured
     * @param string $gdprAcceptanceStatement      Exact statement that was accepted
     * @param string $updated                      Last updated datetime
     * @param bool   $verified                     Whether somebody has checked who they are
     * @param bool   $hasTransport                 Whether they have their own transport
     * @param array<int, Availability> $availability When they are available
     * @return Member
     */
    public function createNew(
        int $id,
        string $anonymousName = '',
        bool $showAnonymousName = false,
        bool $showMemberProfile = false,
        string $anonymousProfile = '',
        int $intergroupPosition = 0,
        string $intergroupPositionRotation = '',
        int $homeGroup = 0,
        bool $isGSR = false,
        mixed $meetingPO = null,
        string $personalEmail = '',
        string $mobileNumber = '',
        string $landlineNumber = '',
        PreferredContact $preferredContact = PreferredContact::Mobile,
        bool $twelfthStepper = false,
        bool $telephoneResponder = false,
        ResponderCertification $responderCertification = ResponderCertification::None,
        bool $telephonePanellist = false,
        int $assignedPanellist = 0,
        string $area = '',
        array $accepts = [],
        bool $gdprAccepted = false,
        string $gdprAcceptedAt = '',
        string $gdprAcceptanceVersion = '',
        string $gdprAcceptanceMethod = '',
        string $gdprAcceptanceStatement = '',
        string $updated = '',
        bool $verified = true,
        bool $hasTransport = false,
        array $availability = []
    ): Member {
        // Named arguments — see createFromSource() above.
        return new TsmlMember(
            id: $id,
            anonymousName: $anonymousName,
            showAnonymousName: $showAnonymousName,
            showMemberProfile: $showMemberProfile,
            anonymousProfile: $anonymousProfile,
            intergroupPosition: $intergroupPosition,
            intergroupPositionRotation: $intergroupPositionRotation,
            homeGroup: $homeGroup,
            isGSR: $isGSR,
            meetingPO: $meetingPO,
            personalEmail: $personalEmail,
            mobileNumber: $mobileNumber,
            landlineNumber: $landlineNumber,
            // A caller can ask for Landline while passing no landline —
            // Reconcile does exactly that when a spreadsheet column is blank.
            // Settle it here so the member cannot be built inconsistent.
            preferredContact: PreferredContact::resolve($preferredContact->value, $landlineNumber),
            twelfthStepper: $twelfthStepper,
            telephoneResponder: $telephoneResponder,
            responderCertification: $responderCertification,
            // Settled here for the same reason as the preferred contact.
            telephonePanellist: TelephonePanellist::resolve($telephonePanellist, $telephoneResponder, $responderCertification),
            assignedPanellist: $assignedPanellist,
            area: $area,
            accepts: $accepts,
            gdprAccepted: $gdprAccepted,
            gdprAcceptedAt: $gdprAcceptedAt,
            gdprAcceptanceVersion: $gdprAcceptanceVersion,
            gdprAcceptanceMethod: $gdprAcceptanceMethod,
            gdprAcceptanceStatement: $gdprAcceptanceStatement,
            updated: $updated,
            verified: $verified,
            hasTransport: $hasTransport,
            availability: $availability
        );
    }

    /**
     * The post ID held by an ACF post object or relationship field.
     *
     * A post object field returns a WP_Post; a relationship field returns an
     * array of posts or IDs, depending on its return format. Only the first
     * entry of an array is used: these are all single-valued on Member.
     *
     * @param mixed $field Raw value as returned by get_field()
     * @return int The post ID, 0 when the field is empty
     */
    private static function firstPostId(mixed $field): int
    {
        if (is_array($field)) {
            $field = $field[0] ?? null;
        }

        if ($field instanceof \WP_Post) {
            return $field->ID;
        }

        return is_numeric($field) ? (int) $field : 0;
    }
}
