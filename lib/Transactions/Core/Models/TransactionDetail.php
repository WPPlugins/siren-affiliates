<?php

namespace Siren\Transactions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Commerce\Models\Amount;

final class TransactionDetail implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /**
     * Length of the name, description, type and units columns. The table
     * definition and the request validations both read it, so they agree.
     */
    public const TEXT_MAX_LENGTH = 255;

    protected int $transactionId;
    protected string $description;
    protected string $name;
    protected Amount $value;
    protected string $type;
    protected string $units;
    protected int $quantity;

    public function __construct(
        int $id,
        int $transactionId,
        string $name,
        string $description,
        string $type,
        Amount $value,
        int $quantity,
        string $units
    )
    {
        $this->units = $units;
        $this->quantity = $quantity;
        $this->id = $id;
        $this->transactionId = $transactionId;
        $this->description = $description;
        $this->name = $name;
        $this->type = $type;
        $this->value = $value;
    }

    /**
     * Returns the quantity of this transaction detail.
     *
     * @return int
     */
    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnits(): string
    {
        return $this->units;
    }

    public function getTransactionId(): int{
        return $this->transactionId;
    }

    public function getDescription(): string{
        return $this->description;
    }

    public function getName(): string{
        return $this->name;
    }

    /**
     * Returns the type identifier for this transaction detail.
     *
     * @return string
     */
    public function getType(): string{
        return $this->type;
    }

    /**
     * Returns the value of this transaction detail as an Amount with its associated currency.
     *
     * @return Amount
     */
    public function getValue(): Amount{
        return $this->value;
    }
}