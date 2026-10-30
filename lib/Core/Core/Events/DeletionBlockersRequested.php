<?php

namespace Siren\Core\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Core\Core\Models\DeletionBlockerList;

/**
 * Asks every domain whether a record still has something attached that must
 * survive it.
 *
 * The domain that owns a record does not know who depends on it. A
 * collaborator does not know about payouts, and a program does not know about
 * obligations. So before a permanent delete, the owner broadcasts this event
 * and the domains that hold the dependents answer with blockers. One blocker
 * is enough to refuse the delete.
 *
 * Listeners should only add things that would be lost or left pointing at
 * nothing: money that is still owed, balances, a paid payout. History that
 * readers already tolerate is not a blocker.
 */
final class DeletionBlockersRequested implements Event
{
    /**
     * Held in an object so the event itself can stay readonly while
     * listeners add to it.
     */
    protected readonly DeletionBlockerList $blockers;

    /**
     * @param class-string $recordType Model class of the record being deleted.
     * @param int|string $recordId Its identity (custom currencies are keyed by code).
     */
    public function __construct(
        protected readonly string $recordType,
        protected readonly int|string $recordId
    ) {
        $this->blockers = new DeletionBlockerList();
    }

    /**
     * @return class-string
     */
    public function getRecordType(): string
    {
        return $this->recordType;
    }

    public function getRecordId(): int|string
    {
        return $this->recordId;
    }

    /**
     * Records a blocker. A count of zero or less is ignored, so listeners can
     * pass a raw count without checking it first.
     */
    public function addBlocker(string $key, int $count, string $singular, string $plural): void
    {
        if ($count <= 0) {
            return;
        }

        $this->blockers->add(new DeletionBlocker($key, $count, $singular, $plural));
    }

    /**
     * @return DeletionBlocker[]
     */
    public function getBlockers(): array
    {
        return $this->blockers->all();
    }

    public static function getId(): string
    {
        return 'deletion_blockers_requested';
    }
}
