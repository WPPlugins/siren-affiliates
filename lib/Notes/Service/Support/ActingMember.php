<?php

namespace Siren\Notes\Service\Support;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Throwable;

/**
 * Names the signed-in member behind an activity note.
 *
 * A note about something a member did links that member, so it shows in
 * their own activity, and keeps their address as `{memberEmail}`. Members
 * have no display name, so the address is the name. The kept address is what
 * the note reads when the member's record cannot be read later, such as on a
 * build with no member records or after the member is removed. When no member
 * is signed in, as in a background import, the note reads "Someone".
 */
class ActingMember
{
    /** What `{memberEmail}` reads when no member is known. */
    public const SOMEONE = 'Someone';

    /** The source type a member is linked under. */
    public const SOURCE_TYPE = 'user';

    public function __construct(protected CurrentUserResolverStrategy $users)
    {
    }

    /**
     * The signed-in member's id and address, or null when no member is signed in.
     *
     * @return array{id: int, email: string}|null
     */
    public function current(): ?array
    {
        try {
            $user = $this->users->getCurrentUser();
        } catch (Throwable $e) {
            return null;
        }

        if ($user === null || (int) $user->getId() <= 0) {
            return null;
        }

        return ['id' => (int) $user->getId(), 'email' => trim($user->getEmail())];
    }

    /**
     * The sources that link the signed-in member, or none.
     *
     * @return list<array{sourceId: int, sourceType: string}>
     */
    public function sources(): array
    {
        $member = $this->current();

        return $member === null ? [] : [['sourceId' => $member['id'], 'sourceType' => self::SOURCE_TYPE]];
    }

    /**
     * The details that name the signed-in member: their address, or "Someone".
     *
     * @return array{memberEmail: string}
     */
    public function details(): array
    {
        $member = $this->current();

        return ['memberEmail' => $member !== null && $member['email'] !== '' ? $member['email'] : self::SOMEONE];
    }
}
