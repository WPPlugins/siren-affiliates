<?php

namespace Siren\Customers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\SplitResult;

/**
 * A merchant split one identity off a customer into a new customer, with the
 * opportunities and sales that came through it and no collaborator link.
 * This is how a merge is undone.
 */
final class CustomerIdentitySplit implements Event
{
    public function __construct(private readonly SplitResult $result)
    {
    }

    public function getResult(): SplitResult
    {
        return $this->result;
    }

    public function getFromId(): int
    {
        return $this->result->from->getId();
    }

    public function getIntoId(): int
    {
        return $this->result->into->getId();
    }

    public static function getId(): string
    {
        return 'customer_identity_split';
    }
}
