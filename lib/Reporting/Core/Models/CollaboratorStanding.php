<?php

namespace Siren\Reporting\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Represents a pre-computed percentile ranking for a collaborator.
 *
 * This model stores percentile rankings based on earnings, updated periodically
 * via batch computation.
 */
final class CollaboratorStanding implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $collaboratorId;
    protected string $currency;
    protected string $periodType;
    protected ?string $periodValue;
    protected int $percentile;
    protected int $totalEarnings;
    protected DateTime $computedAt;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $currency,
        string    $periodType,
        ?string   $periodValue,
        int       $percentile,
        int       $totalEarnings,
        DateTime  $computedAt
    )
    {
        $this->id = $id;
        $this->collaboratorId = $collaboratorId;
        $this->currency = $currency;
        $this->periodType = $periodType;
        $this->periodValue = $periodValue;
        $this->percentile = $percentile;
        $this->totalEarnings = $totalEarnings;
        $this->computedAt = $computedAt;
    }

    /**
     * Get the collaborator ID.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * Get the currency code (e.g., 'USD', 'EUR').
     *
     * @return string
     */
    public function getCurrency(): string
    {
        return $this->currency;
    }

    /**
     * Get the period type ('month' or 'all-time').
     *
     * @return string
     */
    public function getPeriodType(): string
    {
        return $this->periodType;
    }

    /**
     * Get the period value (e.g., '2026-02' for month, null for all-time).
     *
     * @return string|null
     */
    public function getPeriodValue(): ?string
    {
        return $this->periodValue;
    }

    /**
     * Get the percentile ranking (0-100).
     *
     * @return int
     */
    public function getPercentile(): int
    {
        return $this->percentile;
    }

    /**
     * Get the total earnings for this period in cents.
     *
     * @return int
     */
    public function getTotalEarnings(): int
    {
        return $this->totalEarnings;
    }

    /**
     * Get the timestamp when this standing was computed.
     *
     * @return DateTime
     */
    public function getComputedAt(): DateTime
    {
        return $this->computedAt;
    }
}
