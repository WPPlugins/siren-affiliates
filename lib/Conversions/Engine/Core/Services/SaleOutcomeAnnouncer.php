<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\SaleEarnedNothing;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Services\LeftOutEngagements;
use Siren\Notes\Core\Services\HistoricalWriteScope;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Throwable;

/**
 * Announces a sale that earned nothing even though a collaborator had engaged
 * its visitor.
 *
 * It runs after the awards for the sale are done, on every platform and for
 * every way a sale arrives, so a WordPress store's order and a sale sent to
 * the API both leave the same trace. The reasons are those the sale ingestion
 * already answers with ({@see SaleNotAwardedReasons}). Only a sale whose
 * visitor matched an engagement in a program that takes sales is announced.
 * An engagement in a program that does not take sales, such as a lead program,
 * says nothing about a sale. A sale nothing matched, or that no program
 * takes, is not a near miss and raises nothing.
 *
 * The visitor's later sales would meet the same reason each time. The moment
 * ledger remembers `sale-earned-nothing:{opportunity}:{reason}`, so the first
 * sale raises the event and the rest raise nothing. While a historical write
 * is under way nothing is announced and no moment is used up.
 *
 * A sale rule cancels the engagement it leaves out of a sale. When every
 * ended engagement was left out of this very sale, the event says a rule did
 * it, not that they ended. When only some were, it names the others, and the
 * rule's own note covers the rest (docs/architecture/enrollers-own-purchases.md,
 * section 2).
 *
 * Announcing never fails the sale. A fault is logged and the sale carries on.
 */
class SaleOutcomeAnnouncer
{
    /** The reasons that mean the visitor matched an engagement. */
    private const NEAR_MISSES = [
        SaleIngestion::REASON_ENGAGEMENT_USED,
        SaleIngestion::REASON_ENGAGEMENT_ENDED,
        SaleIngestion::REASON_NOT_AWARDED,
    ];

    public function __construct(
        protected ConversionDatastore $conversions,
        protected SaleNotAwardedReasons $reasons,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ProgramsFromConversionTypeService $programs,
        protected MomentLedger $moments,
        protected ?HistoricalWriteScope $historical = null,
        protected ?LeftOutEngagements $leftOut = null
    ) {
    }

    /**
     * Raises {@see SaleEarnedNothing} when the sale's awards came to nothing.
     */
    public function announceWhenNothingWasEarned(Transaction $transaction, int $opportunityId): void
    {
        try {
            $leftOutIds = $this->leftOut?->take($transaction->getId()) ?? [];

            if ($this->historical?->isActive() || $this->hasConversions($transaction)) {
                return;
            }

            $programIds = array_values(array_map(fn(Program $program): int => $program->getId(), $this->programs->getProgramsForConversionType('sale')));

            if ($programIds === []) {
                return;
            }

            [$reason, , $engagements] = $this->reasons->forOpportunity($opportunityId, $programIds);

            if (!in_array($reason, self::NEAR_MISSES, true) || $engagements === []) {
                return;
            }

            $leftOutBySaleRule = false;

            if ($reason === SaleIngestion::REASON_ENGAGEMENT_ENDED && $leftOutIds !== []) {
                $ended = array_values(array_filter($engagements, static fn(Engagement $engagement): bool => !in_array($engagement->getId(), $leftOutIds, true)));
                $leftOutBySaleRule = $ended === [];
                $engagements = $leftOutBySaleRule ? $engagements : $ended;
            }

            if (!$this->moments->first('sale-earned-nothing:' . $opportunityId . ':' . $reason)) {
                return;
            }

            $this->events->broadcast(new SaleEarnedNothing($transaction, $opportunityId, $reason, $engagements, $leftOutBySaleRule));
        } catch (Throwable $e) {
            $this->logger->error('Could not announce a sale that earned nothing: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    private function hasConversions(Transaction $transaction): bool
    {
        try {
            return $this->conversions->andWhere(
                [['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()]],
                1
            ) !== [];
        } catch (DatastoreErrorException $e) {
            // Unknown. Say nothing rather than claim the sale earned nothing.
            $this->logger->logException($e);

            return true;
        }
    }
}
