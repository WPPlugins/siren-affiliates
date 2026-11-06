<?php

namespace Siren\Inbound\Service\Probes;

use DateTimeImmutable;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Service\Services\InboundDeliveryReceiptService;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Reporting\Core\Interfaces\ConnectionProbe;
use Siren\Reporting\Core\Models\ProbeFinding;
use Siren\Reporting\Core\Models\WatchedConnection;

/**
 * Calls an idle store connection broken when its deliveries were verified
 * before and the last one since was refused.
 *
 * That is when its setup screen warns that the signing key no longer
 * matches ({@see InboundDeliveryReceiptService::describe()}). Anything else
 * tells this probe nothing: no refusal does not show the store still sends.
 */
class RefusedDeliveriesProbe implements ConnectionProbe
{
    public const REASON = 'Its last delivery was refused, so the signing key may no longer match.';

    public function __construct(
        protected InboundSourceProviderService $sources,
        protected InboundDeliveryReceiptService $receipts
    ) {
    }

    public function probe(WatchedConnection $connection, DateTimeImmutable $now): ?ProbeFinding
    {
        $inbound = LiveInboundConnections::connectionOf($connection);

        if ($inbound === null) {
            return null;
        }

        $source = $this->sources->get($inbound->getSourceSlug());

        if (!$source instanceof ReportsDeliveries) {
            return null;
        }

        $deliveries = $this->receipts->describe($inbound, $source);

        return $deliveries['refusedSinceVerified'] && $deliveries['lastVerifiedAt'] !== null
            ? ProbeFinding::broken(self::REASON)
            : null;
    }
}
