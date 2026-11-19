<?php

namespace Siren\WordPress\Core\Services;

use Siren\Notes\Core\Interfaces\MemberEmailLookup;

/**
 * Reads a member's address from the WordPress user with that id.
 */
class WordPressMemberEmailLookup implements MemberEmailLookup
{
    /** @inheritDoc */
    public function emailOfMember(int $memberId): ?string
    {
        $user = get_userdata($memberId);

        if (!$user) {
            return null;
        }

        $email = trim((string) $user->user_email);

        return $email !== '' ? $email : null;
    }

    /** @inheritDoc */
    public function emailsOfMembers(array $memberIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        // One query for the whole page. A blog id of 0 reads users of every
        // site on a network, as get_userdata() does.
        $users = get_users(['include' => $ids, 'blog_id' => 0, 'fields' => ['ID', 'user_email'], 'number' => count($ids)]);
        $found = [];

        foreach ($users as $user) {
            $email = trim((string) $user->user_email);

            if ($email !== '') {
                $found[(int) $user->ID] = $email;
            }
        }

        return $found;
    }

    /** @inheritDoc */
    public function idsOfEmails(array $emails): array
    {
        $found = [];

        foreach ($emails as $email) {
            $email = trim((string) $email);

            if ($email === '' || isset($found[strtolower($email)])) {
                continue;
            }

            $user = get_user_by('email', $email);

            if ($user) {
                $found[strtolower($email)] = (int) $user->ID;
            }
        }

        return $found;
    }
}
