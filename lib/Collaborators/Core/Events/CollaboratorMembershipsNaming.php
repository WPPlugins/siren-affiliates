<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Asks which distributors and collaborator groups a collaborator is in, by
 * id and name, so an email can list them and a request can leave out the
 * ones they already hold.
 *
 * Distributors and groups live in their own domains, so each answers for
 * its own kind. A build without a domain, or a plan without it, leaves the
 * kind empty.
 *
 * Kinds are `distributors` and `groups`, as in {@see SignupMembershipsNaming}.
 */
final class CollaboratorMembershipsNaming implements Event
{
    public const DISTRIBUTORS = SignupMembershipsNaming::DISTRIBUTORS;
    public const GROUPS = SignupMembershipsNaming::GROUPS;

    /** @var \ArrayObject<string, array<int, string>> Names by id, by kind. */
    private readonly \ArrayObject $held;

    public function __construct(public readonly int $collaboratorId)
    {
        /** @var \ArrayObject<string, array<int, string>> $held */
        $held = new \ArrayObject();
        $this->held = $held;
    }

    /**
     * @param array<int, string> $namesById
     */
    public function setHeld(string $kind, array $namesById): void
    {
        $this->held[$kind] = $namesById;
    }

    /**
     * @return int[]
     */
    public function getIds(string $kind): array
    {
        return array_map('intval', array_keys($this->held[$kind] ?? []));
    }

    /**
     * @return list<string>
     */
    public function getNames(string $kind): array
    {
        return array_values(array_filter(
            array_map(static fn($name): string => trim((string) $name), $this->held[$kind] ?? []),
            static fn(string $name): bool => $name !== ''
        ));
    }

    public static function getId(): string
    {
        return 'collaborator_memberships_naming';
    }
}
