<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A distributor's sale rules could not tell who placed a sale, so it has not
 * counted the sale for anyone it could have left out.
 *
 * Their records keep the points the sale earned, uncounted, until a manager
 * approves one of the sale's conversions (docs/architecture/enrollers-own-purchases.md,
 * section 2). It carries the distributor's name, so the note needs nothing
 * from the distributor tables, which Lite does not ship.
 */
final class DistributorSaleRulesUnchecked implements Event
{
    /**
     * @param int $distributorId The distributor whose rules could not run.
     * @param string $distributorName Its name, as the note shows it.
     * @param int $transactionId The sale or renewal it has not counted.
     * @param list<int> $collaboratorIds Everyone it has not counted the sale for.
     */
    public function __construct(
        public readonly int $distributorId,
        public readonly string $distributorName,
        public readonly int $transactionId,
        public readonly array $collaboratorIds
    ) {
    }

    public static function getId(): string
    {
        return 'distributor_sale_rules_unchecked';
    }
}
