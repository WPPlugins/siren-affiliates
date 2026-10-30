<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks for the names of the memberships a signup asks for beyond its
 * programs, so an email can list them.
 *
 * A signup from a Siren Cloud application form may name distributors and
 * collaborator groups. Those live in their own domains, so the signup emails
 * raise this event with the ids and each domain answers with the names it
 * holds. A build without a domain leaves its list empty, and the email lists
 * only what it was given.
 *
 * Kinds are `distributors` and `groups`.
 */
final class SignupMembershipsNaming implements Event
{
    public const DISTRIBUTORS = 'distributors';
    public const GROUPS = 'groups';

    /** @var \ArrayObject<string, list<string>> The names each domain answered with, by kind. */
    private readonly \ArrayObject $names;

    /**
     * @param array<string, int[]> $ids The ids of each kind, as the signup names them.
     */
    public function __construct(private readonly array $ids)
    {
        /** @var \ArrayObject<string, list<string>> $names */
        $names = new \ArrayObject();
        $this->names = $names;
    }

    /**
     * @return int[]
     */
    public function getIds(string $kind): array
    {
        return array_values(array_map('intval', $this->ids[$kind] ?? []));
    }

    /**
     * @param list<string> $names
     */
    public function setNames(string $kind, array $names): void
    {
        $this->names[$kind] = $names;
    }

    /**
     * @return list<string>
     */
    public function getNames(string $kind): array
    {
        return $this->names[$kind] ?? [];
    }

    public static function getId(): string
    {
        return 'signup_memberships_naming';
    }
}
