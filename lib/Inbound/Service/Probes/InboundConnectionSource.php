<?php

namespace Siren\Inbound\Service\Probes;

use DateTimeImmutable;
use Siren\Inbound\Core\Datastores\InboundDeliveryReceipt\Interfaces\InboundDeliveryReceiptDatastore;
use Siren\Inbound\Core\Models\InboundDeliveryReceipt;
use Siren\Reporting\Core\Interfaces\ConnectionSource;

/**
 * Lists every live store connection with when it last accepted a delivery.
 *
 * A delivery is accepted when its signature was verified, which the
 * delivery receipts already record ({@see \Siren\Inbound\Service\Services\InboundDeliveryReceiptService}).
 * A source that keeps no receipts, such as Stripe, has none here, and the
 * scan counts its store's sales and visits instead.
 */
class InboundConnectionSource implements ConnectionSource
{
    public function __construct(
        protected LiveInboundConnections $connections,
        protected InboundDeliveryReceiptDatastore $receipts
    ) {
    }

    /** @inheritDoc */
    public function connections(DateTimeImmutable $now): array
    {
        $live = $this->connections->all();

        if ($live === []) {
            return [];
        }

        $lastVerified = [];

        /** @var InboundDeliveryReceipt[] $receipts */
        $receipts = $this->receipts->andWhere([]);

        foreach ($receipts as $receipt) {
            $at = $receipt->getLastVerifiedAt();

            if ($at !== null && $at > ($lastVerified[$receipt->getConnectionId()] ?? 0)) {
                $lastVerified[$receipt->getConnectionId()] = $at;
            }
        }

        $watched = [];

        foreach ($live as $connection) {
            $at = $lastVerified[(int) $connection->getId()] ?? null;
            $watched[] = $this->connections->watched($connection, $at === null ? null : (new DateTimeImmutable())->setTimestamp($at));
        }

        return $watched;
    }
}
