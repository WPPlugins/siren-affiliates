<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A program's sale rules could not tell who placed a sale, so every reward
 * the program makes on it is held for review.
 *
 * Nobody was left out. A manager reads who the program could have credited
 * and approves or rejects each reward (docs/architecture/enrollers-own-purchases.md,
 * section 2).
 */
final class SaleRulesUnchecked implements Event
{
    /**
     * @param int $programId The program whose rules could not run.
     * @param int|null $transactionId The sale, or the renewal, whose rewards are held.
     * @param list<int> $collaboratorIds Every collaborator the program could have credited.
     */
    public function __construct(
        public readonly int $programId,
        public readonly ?int $transactionId,
        public readonly array $collaboratorIds
    ) {
    }

    public static function getId(): string
    {
        return 'sale_rules_unchecked';
    }
}
