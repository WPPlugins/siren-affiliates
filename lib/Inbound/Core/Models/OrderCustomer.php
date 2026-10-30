<?php

namespace Siren\Inbound\Core\Models;

/**
 * Where a paid order names its shopper's email and name in a webhook
 * payload, so Siren can keep a customer for a referred shopper.
 *
 * Pure data, read relative to the payload root. Each list is tried in order
 * and the first path that holds text wins. A name is read whole, or from a
 * first and a last name. The email is hashed under the org's key the moment
 * it is read, and never stored.
 *
 * @see \Siren\Inbound\Core\Models\OutcomeMapping::withCustomer()
 */
final class OrderCustomer
{
    /**
     * @param list<string> $emailPaths Such as `customer_details.email`.
     * @param list<string> $namePaths A whole name, such as `customer_details.name`.
     * @param list<string> $firstNamePaths A first name, such as `customer.first_name`.
     * @param list<string> $lastNamePaths A last name, such as `customer.last_name`.
     */
    public function __construct(
        private array $emailPaths,
        private array $namePaths = [],
        private array $firstNamePaths = [],
        private array $lastNamePaths = []
    ) {
    }

    /**
     * @return list<string>
     */
    public function getEmailPaths(): array
    {
        return $this->emailPaths;
    }

    /**
     * @return list<string>
     */
    public function getNamePaths(): array
    {
        return $this->namePaths;
    }

    /**
     * @return list<string>
     */
    public function getFirstNamePaths(): array
    {
        return $this->firstNamePaths;
    }

    /**
     * @return list<string>
     */
    public function getLastNamePaths(): array
    {
        return $this->lastNamePaths;
    }
}
