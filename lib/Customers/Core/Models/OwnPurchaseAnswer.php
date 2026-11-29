<?php

namespace Siren\Customers\Core\Models;

/**
 * What one read of a sale's buyer found
 * ({@see \Siren\Customers\Core\Interfaces\OwnPurchases::answer()}): the
 * collaborators asked about who bought it, and the store accounts the buyer
 * holds, so a later question about the same buyer reads nothing again.
 *
 * Each account is `<property>:<account>`: Property 0 for the store Siren
 * runs on, or a connected site's Property.
 */
final class OwnPurchaseAnswer
{
    /**
     * @param list<int> $buyers The collaborators asked about who bought the sale.
     * @param list<string> $accounts The buyer's store accounts.
     */
    public function __construct(private readonly array $buyers, private readonly array $accounts)
    {
    }

    /**
     * @return list<int>
     */
    public function getBuyers(): array
    {
        return $this->buyers;
    }

    /**
     * @return list<string>
     */
    public function getAccounts(): array
    {
        return $this->accounts;
    }
}
