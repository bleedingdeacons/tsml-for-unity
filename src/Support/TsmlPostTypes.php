<?php

declare(strict_types=1);

namespace TsmlForUnity\Support;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Groups\TsmlGroupFields;
use TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingFields;
use TsmlForUnity\Meetings\TsmlMeetingFields;
use TsmlForUnity\Members\TsmlMemberFields;
use TsmlForUnity\Positions\TsmlPositionFields;
use TsmlForUnity\PrivacyPolicies\TsmlPrivacyPolicyFields;
use Unity\Core\Interfaces\PostTypes;

/**
 * The post types this plugin stores Unity's models as.
 */
final class TsmlPostTypes implements PostTypes
{
    public function member(): string
    {
        return TsmlMemberFields::POST_TYPE;
    }

    public function position(): string
    {
        return TsmlPositionFields::POST_TYPE;
    }

    public function meeting(): string
    {
        return TsmlMeetingFields::POST_TYPE;
    }

    public function group(): string
    {
        return TsmlGroupFields::POST_TYPE;
    }

    public function intergroupMeeting(): string
    {
        return TsmlIntergroupMeetingFields::POST_TYPE;
    }

    public function privacyPolicy(): string
    {
        return TsmlPrivacyPolicyFields::POST_TYPE;
    }
}
