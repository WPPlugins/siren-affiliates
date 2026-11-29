<?php

namespace Siren\Programs\Core\Models;

use InvalidArgumentException;

/**
 * The record a change to someone's money answer came through: a program, a
 * distributor, or a collaborator group, with its id. It names the flip in
 * {@see \Siren\Programs\Core\Events\CollaboratorStartedEarningMoney}, so
 * Notifications can write its activity note and count an editor's warning.
 *
 * @see docs/architecture/portal-money-orgs.md
 */
final class MoneyCause
{
    public const PROGRAM = 'program';
    public const DISTRIBUTOR = 'distributor';
    public const GROUP = 'group';

    /**
     * @param 'program'|'distributor'|'group' $type
     * @throws InvalidArgumentException When the type is not one of the three, or the id is not positive.
     */
    public function __construct(
        public readonly string $type,
        public readonly int $id,
    ) {
        if (!in_array($type, [self::PROGRAM, self::DISTRIBUTOR, self::GROUP], true) || $id < 1) {
            throw new InvalidArgumentException('A money cause is a program, a distributor or a group, with a positive id.');
        }
    }

    public static function program(int $programId): self
    {
        return new self(self::PROGRAM, $programId);
    }

    public static function distributor(int $distributorId): self
    {
        return new self(self::DISTRIBUTOR, $distributorId);
    }

    public static function group(int $groupId): self
    {
        return new self(self::GROUP, $groupId);
    }
}
