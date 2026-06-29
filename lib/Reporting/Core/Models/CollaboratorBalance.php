<?php

namespace Siren\Reporting\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Represents a pre-aggregated balance for a collaborator by currency and status.
 *
 * This model stores the sum of obligation values grouped by collaborator, currency,
 * and status, enabling fast balance queries without real-time aggregation.
 */
final class CollaboratorBalance implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithModifiedDate;

    protected int $collaboratorId;
    protected string $currency;
    protected string $status;
    protected int $totalValue;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $currency,
        string    $status,
        int       $totalValue,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->collaboratorId = $collaboratorId;
        $this->currency = $currency;
        $this->status = $status;
        $this->totalValue = $totalValue;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
    }

    /**
     * Get the collaborator ID this balance belongs to.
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
     * Get the obligation status ('pending', 'approved', 'complete').
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Get the total value in cents for this currency/status combination.
     *
     * @return int
     */
    public function getTotalValue(): int
    {
        return $this->totalValue;
    }
}
