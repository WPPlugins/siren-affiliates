<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Programs\Service\Services\FixedAmountReview;

/**
 * Keeps each fixed payout that may have been saved 100 times too small, for
 * a notice. Changes no amount. See {@see FixedAmountReview} for the rule.
 *
 * Every amount on the site when it updates is checked, since a site does not
 * record when it took the fixed editor. Siren Cloud runs the same check from
 * {@see \Siren\SaaS\Programs\ReviewFixedAmountsPerOrg}.
 */
class ReviewFixedAmounts implements UpgradeRoutine
{
    public function __construct(
        protected FixedAmountReview $review,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.264';
    }

    public function up(): void
    {
        try {
            $this->review->record();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
