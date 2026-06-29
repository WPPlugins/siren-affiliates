<?php

namespace Siren\Conversions\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Conversion implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $engagementId;
    protected string $type;
    protected ?int $transactionId;
    protected string $status;
    protected ?int $obligationId;

    public function __construct(
        int       $id,
        int       $engagementId,
        ?int      $transactionId,
        ?int      $obligationId,
        string    $type,
        string    $status,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->engagementId = $engagementId;
        $this->transactionId = $transactionId;
        $this->obligationId = $obligationId;
        $this->status = $status;
        $this->type = $type;
    }

    /**
     * Gets the collaborator ID associated with this conversion.
     *
     * @return int
     */
    public function getEngagementId(): int
    {
        return $this->engagementId;
    }

    /**
     * @return int
     */
    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    /**
     * Returns the obligation ID associated with this conversion, or null if no obligation exists.
     *
     * @return int|null
     */
    public function getObligationId(): ?int
    {
        return $this->obligationId;
    }

    /**
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Gets the conversion type, such as "visit" or "conversion".
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

}