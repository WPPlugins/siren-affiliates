<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;

/**
 * A program's sale rule left an engagement out of a sale, so it was
 * cancelled before the resolver ran and earned nothing there.
 *
 * Raised on every edition, so a manager can see why on the sale, the
 * engagement and the collaborator (docs/architecture/enrollers-own-purchases.md,
 * section 2).
 */
final class EngagementLeftOutOfSale implements Event
{
    /**
     * @param Engagement $engagement The engagement the rule left out, before it was cancelled.
     * @param int|null $transactionId The sale it was left out of.
     * @param string $ruleLabel The rule's name in the builder.
     */
    public function __construct(
        public readonly Engagement $engagement,
        public readonly ?int $transactionId,
        public readonly string $ruleLabel
    ) {
    }

    public static function getId(): string
    {
        return 'engagement_left_out_of_sale';
    }
}
