<?php

namespace Siren\Programs\Core\Models;

use InvalidArgumentException;

/**
 * One thing to leave out when reading a collaborator's money answer, so the
 * answer reads as it stood before a change that added it: a program or a
 * distributor as a whole, or one collaborator group's binding to one.
 *
 * A change that started a whole program or distributor paying (its units
 * moved to a monetary currency, it left draft, or it was just created) leaves
 * out the record. A group bound to a money program leaves out that one
 * binding, so she still counts the program when she reaches it some other
 * way, directly or through another group.
 *
 * {@see \Siren\Programs\Core\Services\CollaboratorMoneyService::paysMoneyWithout()}
 * reads it, and {@see \Siren\Programs\Core\Services\MoneyInvitePreview}
 * reads the same answer the other way round.
 */
final class MoneyAssumption
{
    /**
     * @param 'program'|'distributor' $type What is left out.
     * @param int $id Its id.
     * @param int|null $groupId When set, only this group's binding to it is left out.
     * @throws InvalidArgumentException When the type is neither, or an id is not positive.
     */
    public function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly ?int $groupId = null,
    ) {
        if (!in_array($type, [MoneyCause::PROGRAM, MoneyCause::DISTRIBUTOR], true) || $id < 1 || ($groupId !== null && $groupId < 1)) {
            throw new InvalidArgumentException('A money assumption leaves out a program or a distributor, or one group binding to one.');
        }
    }

    public static function withoutProgram(int $programId): self
    {
        return new self(MoneyCause::PROGRAM, $programId);
    }

    public static function withoutDistributor(int $distributorId): self
    {
        return new self(MoneyCause::DISTRIBUTOR, $distributorId);
    }

    /**
     * @param 'program'|'distributor' $type
     */
    public static function withoutGroupBinding(int $groupId, string $type, int $id): self
    {
        return new self($type, $id, $groupId);
    }
}
