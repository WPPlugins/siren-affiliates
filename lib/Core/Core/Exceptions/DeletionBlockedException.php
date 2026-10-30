<?php

namespace Siren\Core\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Core\Models\DeletionBlocker;

/**
 * A permanent delete was refused because the record still has something
 * attached that must not be lost.
 *
 * It extends the datastore error so a caller that only knows the datastore
 * contract still treats it as a failed delete. REST controllers catch it
 * first and answer 409 with the message.
 */
class DeletionBlockedException extends DatastoreErrorException
{
    /** @var DeletionBlocker[] */
    protected array $blockers;

    /**
     * @param DeletionBlocker[] $blockers
     */
    public function __construct(string $message, array $blockers = [])
    {
        parent::__construct($message);
        $this->blockers = $blockers;
    }

    /**
     * @return DeletionBlocker[]
     */
    public function getBlockers(): array
    {
        return $this->blockers;
    }

    /**
     * @return array<int, array{key: string, count: int, label: string}>
     */
    public function getBlockersAsArray(): array
    {
        return array_map(fn(DeletionBlocker $blocker) => $blocker->toArray(), $this->blockers);
    }
}
