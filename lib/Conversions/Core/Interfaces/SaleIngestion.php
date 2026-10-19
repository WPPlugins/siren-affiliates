<?php

namespace Siren\Conversions\Core\Interfaces;

use Siren\Commerce\Events\SaleTriggered;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Records a sale reported from outside the site's own integrations, such as
 * an ingestion route or a forwarded event, and says what came of it.
 *
 * The Conversions engine meets it. Code in other domains that ingests a sale
 * depends on this contract, never on the engine's classes.
 */
interface SaleIngestion
{
    /** A transaction and at least one conversion were recorded. */
    public const STATUS_CREATED = 'created';

    /** A transaction was recorded, but no program awarded a conversion. */
    public const STATUS_RECORDED = 'recorded';

    /** The order was ingested before. Nothing new was recorded. */
    public const STATUS_DUPLICATE = 'duplicate';

    /** The tracking id matches no opportunity. Nothing was recorded. */
    public const STATUS_UNATTRIBUTED = 'unattributed';

    /** No active program takes sales, or a listener refused the sale. Nothing was recorded. */
    public const STATUS_IGNORED = 'ignored';

    /** No collaborator ever had an engagement on the opportunity. */
    public const REASON_NO_ENGAGEMENT = 'no_engagement';

    /** Every engagement on the opportunity already earned its conversion. */
    public const REASON_ENGAGEMENT_USED = 'engagement_used';

    /** The engagements on the opportunity expired or were cancelled. */
    public const REASON_ENGAGEMENT_ENDED = 'engagement_ended';

    /** An engagement is active and no program awarded a conversion for this sale. */
    public const REASON_NOT_AWARDED = 'not_awarded';

    /**
     * @param bool $completeWhenRecorded Announce the transaction as complete once it is recorded.
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string, reason?: string}
     */
    public function ingest(SaleTriggered $sale, bool $completeWhenRecorded = true): array;

    /**
     * The answer for a sale whose order was recorded before, through another
     * path than ingestion's own look.
     *
     * @return array{status: string, created: bool, transactionId: int|null, conversions: array<int, array{id: int, status: string}>, message: string}
     */
    public function duplicateOf(Transaction $transaction): array;
}
