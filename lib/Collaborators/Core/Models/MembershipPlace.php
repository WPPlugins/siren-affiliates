<?php

namespace Siren\Collaborators\Core\Models;

/**
 * A program, a distributor or a collaborator group, named by kind and id.
 *
 * The kind is a string so code every edition loads can name a distributor
 * or a group without loading their domains.
 */
final class MembershipPlace
{
    public const PROGRAM = 'program';
    public const DISTRIBUTOR = 'distributor';
    public const COLLABORATOR_GROUP = 'collaborator_group';

    public function __construct(
        public readonly string $type,
        public readonly int $id
    ) {
    }

    public static function program(int $programId): self
    {
        return new self(self::PROGRAM, $programId);
    }

    public static function distributor(int $distributorId): self
    {
        return new self(self::DISTRIBUTOR, $distributorId);
    }

    public static function collaboratorGroup(int $groupId): self
    {
        return new self(self::COLLABORATOR_GROUP, $groupId);
    }
}
