<?php

namespace Siren\Obligations\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Every status an obligation can hold, in one place.
 *
 * The create and update routes used to validate against a list of their own
 * ('pending', 'fulfilled', 'cancelled') that had drifted from what the rest of
 * the system writes. They accepted 'fulfilled', which nothing reads, and
 * refused 'approved', 'rejected', 'complete' and 'draft', which are real.
 * Anything that needs to know whether a string is an obligation status reads
 * it here.
 *
 * Fulfillment generation pays `approved` obligations and no other status.
 *
 * @see \Siren\Obligations\Core\Services\ObligationBulkActionService
 * @see \Siren\Obligations\Rest\Service\CreateNewObligation
 * @see \Siren\Obligations\Rest\Service\UpdateObligation
 */
class ObligationStatuses
{
    use Enum;

    /** Calculated for a conversion that is still waiting for approval. */
    public const Draft = 'draft';

    /**
     * Owed. Its conversion was approved, or a merchant approved it by hand
     * from the Obligations screen. Waiting for a fulfillment. The one status
     * fulfillment generation pays.
     */
    public const Approved = 'approved';

    /** Denied. Never paid. */
    public const Rejected = 'rejected';

    /** Included in a payout. */
    public const Complete = 'complete';

    /** Moved to trash by the bulk delete action. */
    public const Deleted = 'deleted';

    /** Moved to trash by the first DELETE on the record. */
    public const Cancelled = 'cancelled';

    /**
     * The statuses a create or update request may name.
     *
     * This is the whole vocabulary. It is a method of its own so the two
     * routes share one definition, and so a status that should stop being
     * writable by hand has one place to be taken out.
     *
     * @return string[]
     */
    public static function writable(): array
    {
        return [
            self::Draft,
            self::Approved,
            self::Rejected,
            self::Complete,
            self::Deleted,
            self::Cancelled,
        ];
    }
}
