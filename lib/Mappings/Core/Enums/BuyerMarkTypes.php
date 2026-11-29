<?php

namespace Siren\Mappings\Core\Enums;

/**
 * Mapping types a buyer's marks take that both sides of a store's move to
 * Siren Cloud read: the move's mapping channel, which writes them, and the
 * enroller engine, which reads them. Mappings core ships in every build,
 * so neither side names a class an edition leaves out (fix S23-G6).
 */
final class BuyerMarkTypes
{
    /**
     * The mark of the store account a buyer's record was made for: plain on
     * the store that made it, qualified with the store's Property once the
     * move lands it on Siren Cloud. Its external id is the store's own id
     * for the customer's account. It repeats
     * `Siren\Plus\Core\Enrollers\Services\BuyerRecordMarks::MAPPING_TYPE`
     * for readers outside the buyer path, such as the credit and payout
     * webhooks.
     */
    public const ACCOUNT = 'buyer_account';

    /**
     * What a buyer's `buyer_account` mark becomes on a collaborator Siren
     * Cloud already had, qualified with the store's Property like the mark.
     * Its external id is the store account. No buyer reader reads it, so
     * the collaborator wears no badge and its bindings count as anyone's.
     */
    public const FOLDED = 'wpmig-folded-buyer';
}
