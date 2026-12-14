<?php

declare(strict_types=1);

namespace TsmlForUnity\IntergroupMeetings;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use TsmlForUnity\Repositories\AbstractPostRepository;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeeting;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingFactory;
use Unity\IntergroupMeetings\Interfaces\IntergroupMeetingRepository;
use function update_field;
use function wp_delete_post;

/**
 * TSML Intergroup Meeting Repository
 *
 * @extends AbstractPostRepository<IntergroupMeeting>
 */
class TsmlIntergroupMeetingRepository extends AbstractPostRepository implements IntergroupMeetingRepository
{
    public function __construct(private readonly IntergroupMeetingFactory $factory)
    {
    }

    protected function postType(): string
    {
        return TsmlIntergroupMeetingFields::POST_TYPE;
    }

    protected function hydrate(int $id): IntergroupMeeting
    {
        return $this->factory->createFromSource($id);
    }

    public function findById(int $id): ?IntergroupMeeting
    {
        return parent::findById($id);
    }

    public function findByValue(string $key, string $value): ?IntergroupMeeting
    {
        return parent::findByValue($key, $value);
    }

    /**
     * Save intergroup meeting data
     *
     * Uses update_field() for the ACF relationship fields so that the data
     * is stored in the format ACF expects. This ensures the values are visible
     * in the ACF admin UI and that get_field() reads them correctly.
     *
     * Field keys are resolved dynamically via AcfFieldKeyResolver (cached
     * at activation time) rather than hardcoded, so they stay correct if
     * the ACF field group is ever re-imported with new keys.
     *
     * @param IntergroupMeeting $intergroupMeeting
     * @return bool
     */
    public function save(IntergroupMeeting $intergroupMeeting): bool
    {
        $id = $intergroupMeeting->getId();

        // Use update_field() with the ACF field KEY (not the field name).
        //
        // When called with a field name like 'attending_groups', ACF must
        // resolve the key via the shadow meta row (_attending_groups →
        // field_xxx). If that shadow row doesn't exist — e.g. the post
        // was created via the API and never saved in the ACF admin —
        // the lookup fails silently and nothing is written.
        //
        // Passing the field key directly bypasses this lookup entirely,
        // so the write always succeeds. ACF will also create the shadow
        // meta row automatically, so future get_field() calls by name
        // will work too.
        $attendeesKey = AcfFieldKeyResolver::getKey(TsmlIntergroupMeetingFields::FIELD_ATTENDEES);
        $officersKey = AcfFieldKeyResolver::getKey(TsmlIntergroupMeetingFields::FIELD_ATTENDING_OFFICERS);

        if ($attendeesKey) {
            update_field(
                $attendeesKey,
                $intergroupMeeting->getGroupAttendees(),
                $id
            );
        }

        if ($officersKey) {
            update_field(
                $officersKey,
                $intergroupMeeting->getOfficersAttending(),
                $id
            );
        }

        return true;
    }

    /**
     * Delete an intergroup meeting
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool
    {
        return (bool) wp_delete_post($id, true);
    }
}
