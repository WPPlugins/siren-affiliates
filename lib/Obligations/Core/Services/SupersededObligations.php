<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Keeps an obligation that was replaced after its sale changed from being
 * paid again.
 *
 * When a sale is partly refunded, each of its unpaid rewards that changed is
 * rejected and another obligation takes its place, or none does when the
 * reward came to nothing. The rejected obligation must stay out of every
 * payout: approving, restoring or completing it by hand would pay the reward
 * twice. Every route that can change an obligation's status asks here first.
 *
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
 */
class SupersededObligations
{
    /** The statuses a replaced obligation may still be given, none of them payable. */
    public const ALLOWED_STATUSES = [ObligationStatuses::Rejected, ObligationStatuses::Deleted, ObligationStatuses::Cancelled];

    public function __construct(
        protected ObligationSupersessionDatastore $supersessions,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Whether another obligation replaced this one, or it was rejected with
     * nothing in its place, after its sale changed. When that cannot be read
     * the answer is yes, so a reward is never paid twice by mistake.
     */
    public function wasSuperseded(int $obligationId): bool
    {
        try {
            return $this->supersessions->andWhere([
                ['column' => 'supersededObligationId', 'operator' => '=', 'value' => $obligationId],
            ], 1) !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return true;
        }
    }

    /**
     * Whether the obligation may be given this status.
     */
    public function mayBecome(Obligation $obligation, string $status): bool
    {
        return in_array($status, self::ALLOWED_STATUSES, true) || !$this->wasSuperseded($obligation->getId());
    }
}
