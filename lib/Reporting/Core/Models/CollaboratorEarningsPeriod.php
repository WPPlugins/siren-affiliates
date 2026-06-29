<?php

namespace Siren\Reporting\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Represents a pre-aggregated earnings total for a specific time period.
 *
 * This model stores earnings grouped by collaborator, currency, and time period
 * (day or month), enabling fast chart queries without real-time aggregation.
 */
final class CollaboratorEarningsPeriod implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithModifiedDate;

    protected int $collaboratorId;
    protected string $currency;
    protected string $periodType;
    protected string $periodValue;
    protected int $totalValue;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $currency,
        string    $periodType,
        string    $periodValue,
        int       $totalValue,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->collaboratorId = $collaboratorId;
        $this->currency = $currency;
        $this->periodType = $periodType;
        $this->periodValue = $periodValue;
        $this->totalValue = $totalValue;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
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
     * Get the period type ('day' or 'month').
     *
     * @return string
     */
    public function getPeriodType(): string
    {
        return $this->periodType;
    }

    /**
     * Get the period value (e.g., '2026-02-04' for day, '2026-02' for month).
     *
     * @return string
     */
    public function getPeriodValue(): string
    {
        return $this->periodValue;
    }

    /**
     * Get the total value in cents for this period.
     *
     * @return int
     */
    public function getTotalValue(): int
    {
        return $this->totalValue;
    }
}
