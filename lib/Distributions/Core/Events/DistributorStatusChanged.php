<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a distributor's status is changed via a bulk action.
 *
 * Carries the distributor ID and the new status so downstream listeners
 * can look up the entity and create activity notes.
 *
 * @see \Siren\Distributions\Service\Rest\DistributorBulkAction
 */
class DistributorStatusChanged implements Event
{
    protected int $distributorId;
    protected string $newStatus;

    /**
     * @param int $distributorId The ID of the distributor that changed status.
     * @param string $newStatus The new status value that was applied.
     */
    public function __construct(int $distributorId, string $newStatus)
    {
        $this->distributorId = $distributorId;
        $this->newStatus = $newStatus;
    }

    /**
     * Returns the ID of the distributor that changed status.
     *
     * @return int
     */
    public function getDistributorId(): int
    {
        return $this->distributorId;
    }

    /**
     * Returns the new status value.
     *
     * @return string
     */
    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'distributor_status_changed';
    }
}
