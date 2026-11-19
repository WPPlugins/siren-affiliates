<?php

namespace Siren\Notes\Core\Interfaces;

/**
 * Finds the email address of members by their id, so a note can name a member
 * when it is shown.
 *
 * A note never stores a member's address. It links the member's record, and
 * the feed asks this lookup for the address each time it shows the note. A
 * member who was removed or erased is simply not found, and the note reads
 * "a member".
 *
 * Each platform keeps its members in its own place (WordPress users, Siren
 * Cloud's user records), so core asks through this seam and never calls the
 * platform. A platform with no member directory finds nobody.
 *
 * @see \Siren\WordPress\Core\Services\WordPressMemberEmailLookup
 * @see \Siren\SaaS\Activity\UserDatastoreMemberEmailLookup
 * @see \Siren\Notes\Engine\Service\Support\NoMemberEmailLookup
 */
interface MemberEmailLookup
{
    /**
     * @param int $memberId The member's id on the platform.
     * @return string|null The member's address, or null when they no longer exist or have none.
     */
    public function emailOfMember(int $memberId): ?string;

    /**
     * The addresses of many members in one read, for a page of notes.
     *
     * @param list<int> $memberIds
     * @return array<int, string> The address of each member found, by id. A member who no longer exists, or has no address, is left out.
     */
    public function emailsOfMembers(array $memberIds): array;

    /**
     * The id of each member who holds one of these addresses, for the cleanup
     * that takes an address out of an older note and links the member instead.
     *
     * @param list<string> $emails
     * @return array<string, int> The member's id by lower case address. An address nobody holds is left out.
     */
    public function idsOfEmails(array $emails): array;
}
