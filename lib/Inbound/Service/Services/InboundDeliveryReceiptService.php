<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Inbound\Core\Datastores\InboundDeliveryReceipt\Interfaces\InboundDeliveryReceiptDatastore;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Models\InboundDeliveryReceipt;

/**
 * Keeps a short record of what reached each inbound connection.
 *
 * Per connection and event type it keeps when the first and the latest
 * verified deliveries arrived, the first store that sent one, and when a
 * delivery was last refused, why, and which store it named. A setup screen
 * reads it ({@see self::describe()}) to tick each webhook as it starts
 * working and to say when the platform is sending but the key does not
 * match.
 *
 * Writes are kept few. A type's first verified delivery always writes. Later
 * ones only move the latest time once it is an hour old, or when a refusal
 * came after it, so a busy store does not write on every order. A refusal
 * writes unless the record already shows a refusal newer than any verified
 * delivery. A failed write never stops a delivery, so every write here
 * swallows a storage error.
 *
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 */
class InboundDeliveryReceiptService
{
    /** How old the latest verified time may get before a verified delivery moves it. */
    public const VERIFIED_REFRESH_SECONDS = 3600;

    public function __construct(protected InboundDeliveryReceiptDatastore $receipts)
    {
    }

    /**
     * The current Unix time.
     */
    protected function now(): int
    {
        return time();
    }

    /**
     * Notes a delivery whose signature matched the connection's key.
     *
     * @param InboundConnection $connection The connection it reached.
     * @param string $topic The event type, one the source reads.
     * @param string|null $sender The store the delivery named.
     */
    public function recordVerified(InboundConnection $connection, string $topic, ?string $sender): void
    {
        $connectionId = $connection->getId();

        if ($connectionId === null || $topic === '') {
            return;
        }

        $now = $this->now();

        try {
            $receipt = $this->find($connectionId, $topic);

            if ($receipt === null) {
                $this->receipts->create([
                    'connectionId' => $connectionId,
                    'topic' => $topic,
                    'firstVerifiedAt' => $now,
                    'lastVerifiedAt' => $now,
                    'sender' => $sender,
                ]);

                return;
            }

            $changes = [];

            if ($receipt->getFirstVerifiedAt() === null) {
                $changes['firstVerifiedAt'] = $now;
            }

            $last = $receipt->getLastVerifiedAt();
            $refused = $receipt->getLastRefusedAt();

            if ($last === null || $now - $last >= self::VERIFIED_REFRESH_SECONDS || ($refused !== null && $refused >= $last)) {
                $changes['lastVerifiedAt'] = $now;
            }

            if ($receipt->getSender() === null && $sender !== null) {
                $changes['sender'] = $sender;
            }

            if ($changes !== []) {
                $this->receipts->update($receipt->getId(), $changes);
            }
        } catch (DuplicateEntryException | DatastoreErrorException) {
            // Another delivery of the same type wrote first, or storage is
            // down. Either way the delivery itself goes on.
        }
    }

    /**
     * Notes a delivery that was refused before anything was read from it.
     *
     * @param InboundConnection $connection The connection it reached.
     * @param string|null $topic The event type it named, when the source reads that type. Null keeps it under the empty topic.
     * @param string|null $sender The store it named. Not verified.
     * @param string $reason One of the InboundDeliveryReceipt::REFUSED_ constants.
     */
    public function recordRefused(InboundConnection $connection, ?string $topic, ?string $sender, string $reason): void
    {
        $connectionId = $connection->getId();

        if ($connectionId === null) {
            return;
        }

        $topic ??= '';
        $now = $this->now();

        try {
            $receipt = $this->find($connectionId, $topic);

            if ($receipt === null) {
                $this->receipts->create([
                    'connectionId' => $connectionId,
                    'topic' => $topic,
                    'lastRefusedAt' => $now,
                    'refusedReason' => $reason,
                    'refusedSender' => $sender,
                ]);

                return;
            }

            $refused = $receipt->getLastRefusedAt();
            $verified = $receipt->getLastVerifiedAt();
            $alreadyNewest = $refused !== null && ($verified === null || $refused > $verified);

            if ($alreadyNewest && $receipt->getRefusedReason() === $reason && $now - $refused < 60) {
                return;
            }

            $this->receipts->update($receipt->getId(), [
                'lastRefusedAt' => $now,
                'refusedReason' => $reason,
                'refusedSender' => $sender,
            ]);
        } catch (DuplicateEntryException | DatastoreErrorException) {
            // The note is a convenience. A refused delivery stays refused.
        }
    }

    /**
     * Deletes everything noted for a connection, when it is disconnected.
     */
    public function forget(int $connectionId): void
    {
        try {
            // A connection has one row per event type its source reads, so
            // a handful at most.
            /** @var InboundDeliveryReceipt[] $rows */
            $rows = $this->receipts->andWhere([
                ['column' => 'connectionId', 'operator' => '=', 'value' => $connectionId],
            ]);
            $ids = array_map(static fn(InboundDeliveryReceipt $row): int => $row->getId(), $rows);

            foreach ($ids as $id) {
                $this->receipts->delete($id);
            }
        } catch (DatastoreErrorException) {
            // A new connection gets a new id, so old rows never show on it.
        }
    }

    /**
     * What a setup screen shows about a connection's deliveries.
     *
     * - `topics`: each event type the source reads, whether the connection
     *   needs it, and when its first and latest verified deliveries arrived.
     * - `sender`: the store the earliest verified delivery named.
     * - `lastVerifiedAt`: the latest verified delivery of any type.
     * - `lastRefused`: the latest refused delivery, with its type, reason and
     *   the store it named, or null.
     * - `refusedSinceVerified`: whether that refusal came after every
     *   verified delivery, which is when a screen should warn.
     *
     * Times are ISO 8601 in UTC.
     *
     * @return array{topics: list<array{topic: string, required: bool, firstVerifiedAt: string|null, lastVerifiedAt: string|null}>, sender: string|null, lastVerifiedAt: string|null, lastRefused: array{at: string, topic: string|null, reason: string|null, sender: string|null}|null, refusedSinceVerified: bool}
     */
    public function describe(InboundConnection $connection, ReportsDeliveries $source): array
    {
        $byTopic = [];
        $connectionId = $connection->getId();

        if ($connectionId !== null) {
            try {
                /** @var InboundDeliveryReceipt[] $rows */
                $rows = $this->receipts->andWhere([
                    ['column' => 'connectionId', 'operator' => '=', 'value' => $connectionId],
                ]);

                foreach ($rows as $row) {
                    $byTopic[$row->getTopic()] = $row;
                }
            } catch (DatastoreErrorException) {
                $byTopic = [];
            }
        }

        $topics = [];

        foreach ($source->deliveryTopics() as $topic) {
            $row = $byTopic[$topic['topic']] ?? null;
            $topics[] = [
                'topic' => $topic['topic'],
                'required' => $topic['required'],
                'firstVerifiedAt' => self::iso($row?->getFirstVerifiedAt()),
                'lastVerifiedAt' => self::iso($row?->getLastVerifiedAt()),
            ];
        }

        $sender = null;
        $senderSince = null;
        $lastVerified = null;
        $refused = null;

        foreach ($byTopic as $row) {
            $first = $row->getFirstVerifiedAt();

            if ($row->getSender() !== null && $first !== null && ($senderSince === null || $first < $senderSince)) {
                $sender = $row->getSender();
                $senderSince = $first;
            }

            if ($row->getLastVerifiedAt() !== null && ($lastVerified === null || $row->getLastVerifiedAt() > $lastVerified)) {
                $lastVerified = $row->getLastVerifiedAt();
            }

            if ($row->getLastRefusedAt() !== null && ($refused === null || $row->getLastRefusedAt() > (int) $refused->getLastRefusedAt())) {
                $refused = $row;
            }
        }

        $refusedAt = $refused?->getLastRefusedAt();

        return [
            'topics' => $topics,
            'sender' => $sender,
            'lastVerifiedAt' => self::iso($lastVerified),
            'lastRefused' => $refused === null || $refusedAt === null ? null : [
                'at' => (string) self::iso($refusedAt),
                'topic' => $refused->getTopic() === '' ? null : $refused->getTopic(),
                'reason' => $refused->getRefusedReason(),
                'sender' => $refused->getRefusedSender(),
            ],
            'refusedSinceVerified' => $refusedAt !== null && ($lastVerified === null || $refusedAt > $lastVerified),
        ];
    }

    protected function find(int $connectionId, string $topic): ?InboundDeliveryReceipt
    {
        $rows = $this->receipts->andWhere([
            ['column' => 'connectionId', 'operator' => '=', 'value' => $connectionId],
            ['column' => 'topic', 'operator' => '=', 'value' => $topic],
        ], 1);

        $row = $rows[0] ?? null;

        return $row instanceof InboundDeliveryReceipt ? $row : null;
    }

    private static function iso(?int $time): ?string
    {
        return $time === null ? null : gmdate('Y-m-d\TH:i:s\Z', $time);
    }
}
