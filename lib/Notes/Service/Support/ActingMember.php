<?php

namespace Siren\Notes\Service\Support;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Throwable;

/**
 * Names the signed-in member behind an activity note, without storing who
 * they are.
 *
 * A note about something a member did links that member as a source of type
 * `user`, so it shows in their own activity. The note keeps no address. Its
 * `{memberEmail}` is filled when the note is shown, from the member's record
 * ({@see \Siren\Notes\Core\Interfaces\MemberEmailLookup}), and reads
 * "a member" when that record is gone.
 *
 * What the note does store is a marker that holds no personal data: "a
 * member" when a member acted, "the system" when Siren did it on its own, and
 * "Someone" when no one is known. The marker tells the reader which of the
 * three it is.
 *
 * The signed-in member is only the actor for a change a request made for the
 * person behind it. {@see detailsForId()} names the member an event carries,
 * and reads "the system" when the event carries none.
 */
class ActingMember
{
    /** What `{memberEmail}` reads when no member is known. */
    public const SOMEONE = 'Someone';

    /** What `{memberEmail}` reads when no member acted, so Siren did it on its own. */
    public const SYSTEM = 'the system';

    /** What a note stores when a member acted. The linked member supplies who when the note is shown. */
    public const A_MEMBER = 'a member';

    /** The source type a member is linked under. */
    public const SOURCE_TYPE = 'user';

    /**
     * The source type of a member the note is about, such as the member
     * given access to a store or added to the org. The member who acted is
     * still linked as {@see SOURCE_TYPE}. The note shows this member's
     * address as `{affectedMemberEmail}`, read from their record when it is
     * shown, in the same batch as the members who acted
     * ({@see \Siren\Notes\Service\Listeners\RegisterExtendedNoteResolvers}).
     */
    public const AFFECTED_SOURCE_TYPE = 'member';

    public function __construct(protected CurrentUserResolverStrategy $users)
    {
    }

    /**
     * The signed-in member's id, or null when no member is signed in.
     *
     * @return array{id: int}|null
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

        return ['id' => (int) $user->getId()];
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
     * The details that name the signed-in member: "a member", or "Someone"
     * when no member is signed in.
     *
     * @return array{memberEmail: string}
     */
    public function details(): array
    {
        return ['memberEmail' => $this->current() !== null ? self::A_MEMBER : self::SOMEONE];
    }

    /**
     * The details that name the signed-in member, or the system when no member
     * is signed in.
     *
     * Only a listener of an event that a request raises for the person making
     * it uses this one, such as a REST action event. Anything the engine can
     * raise names its member from the event instead
     * ({@see detailsForId()}), because the engine runs inside whoever's
     * request happens to be open, a shopper's checkout included.
     *
     * @return array{memberEmail: string}
     */
    public function detailsOrSystem(): array
    {
        return ['memberEmail' => $this->current() !== null ? self::A_MEMBER : self::SYSTEM];
    }

    /**
     * The details that name the member an event says acted.
     *
     * An event carries the member only when a person started the change.
     * With no id the system acted, whoever is signed in.
     *
     * @return array{memberEmail: string}
     */
    public function detailsForId(?int $memberId): array
    {
        return ['memberEmail' => $memberId !== null && $memberId > 0 ? self::A_MEMBER : self::SYSTEM];
    }

    /**
     * The sources that link the member an event says acted, or none.
     *
     * @return list<array{sourceId: int, sourceType: string}>
     */
    public function sourcesForId(?int $memberId): array
    {
        return $memberId !== null && $memberId > 0 ? [['sourceId' => $memberId, 'sourceType' => self::SOURCE_TYPE]] : [];
    }

    /**
     * The source that links a member the note is about, or none.
     *
     * @return list<array{sourceId: int, sourceType: string}>
     */
    public static function affected(int $memberId): array
    {
        return $memberId > 0 ? [['sourceId' => $memberId, 'sourceType' => self::AFFECTED_SOURCE_TYPE]] : [];
    }
}
