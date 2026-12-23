<?php

declare(strict_types=1);

namespace TsmlForUnity\Groups;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

use InvalidArgumentException;
use Unity\Groups\Interfaces\GroupContactWriter;

use function get_post_type;
use function update_post_meta;
use function wp_slash;

/**
 * Writes a group's email and contacts where 12 Step Meeting List keeps them.
 */
final class TsmlGroupContactWriter implements GroupContactWriter
{
    public function saveEmail(int $groupId, string $email): bool
    {
        if (!$this->isGroup($groupId)) {
            return false;
        }

        $this->write($groupId, TsmlGroupFields::EMAIL, $email);

        return true;
    }

    public function saveContacts(int $groupId, array $contacts): bool
    {
        if (count($contacts) > self::MAX_CONTACTS) {
            throw new InvalidArgumentException('A group has at most ' . self::MAX_CONTACTS . ' contacts.');
        }
        if (!$this->isGroup($groupId)) {
            return false;
        }

        $contacts = array_values($contacts);
        for ($i = 0; $i < self::MAX_CONTACTS; $i++) {
            // The places left over are cleared.
            $contact = $contacts[$i] ?? null;
            $prefix = TsmlGroupFields::CONTACT_PREFIX . ($i + 1);
            $this->write($groupId, $prefix . '_name', $contact?->getName() ?? '');
            $this->write($groupId, $prefix . '_email', $contact?->getEmail() ?? '');
            $this->write($groupId, $prefix . '_phone', $contact?->getPhone() ?? '');
        }

        return true;
    }

    private function isGroup(int $id): bool
    {
        return $id > 0 && get_post_type($id) === TsmlGroupFields::POST_TYPE;
    }

    /** update_post_meta() answers false for a value that has not changed, so its answer says nothing. */
    private function write(int $groupId, string $key, string $value): void
    {
        update_post_meta($groupId, $key, wp_slash($value));
    }
}
