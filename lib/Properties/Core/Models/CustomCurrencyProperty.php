<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One binding: a custom currency belongs to a store. Store credit in the
 * currency can be held, redeemed and spent only at the stores it is bound to.
 *
 * SaaS-only, like {@see Property}. A currency is identified by its code,
 * which is unique within the org.
 */
final class CustomCurrencyProperty implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $currencyCode;
    protected int $propertyId;

    public function __construct(int $id, string $currencyCode, int $propertyId, ?DateTime $createdDate = null)
    {
        $this->id = $id;
        $this->currencyCode = $currencyCode;
        $this->propertyId = $propertyId;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getCurrencyCode(): string
    {
        return $this->currencyCode;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }
}
