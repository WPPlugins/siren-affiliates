<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Notes\Core\Interfaces\MemberEmailLookup;

/**
 * The default lookup for a platform with no member directory to read. It
 * finds nobody, so a note reads "a member" and keeps the member link.
 * WordPress and Siren Cloud bind their own.
 */
class NoMemberEmailLookup implements MemberEmailLookup
{
    /** @inheritDoc */
    public function emailOfMember(int $memberId): ?string
    {
        return null;
    }

    /** @inheritDoc */
    public function emailsOfMembers(array $memberIds): array
    {
        return [];
    }

    /** @inheritDoc */
    public function idsOfEmails(array $emails): array
    {
        return [];
    }
}
