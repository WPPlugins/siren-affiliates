<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Customers\Core\Exceptions\CustomerDataRequestFailedException;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerErasureReport;
use Siren\Customers\Core\Models\CustomerReference;

/**
 * Exports or erases what Siren holds about one shopper.
 *
 * On a store that keeps its own Siren data, and on Siren Cloud, this runs
 * every registered {@see CustomerDataSource}. On a site connected to Siren
 * Cloud it asks Cloud, which holds the site's records.
 *
 * The shopper is named by the identifiers the store knows them by, and by
 * their email, which finds the customers whose identities hold its keyed
 * hash. The plain `user` type always means a WordPress user of the site
 * asking.
 */
interface CustomerDataRequests
{
    /** The records are kept in this site's own database. */
    public const STORED_LOCALLY = 'local';

    /** The records are kept in Siren Cloud. */
    public const STORED_IN_CLOUD = 'cloud';

    /**
     * @param list<CustomerReference> $references
     * @param list<int> $opportunityIds Opportunities named directly, by a merchant who knows them.
     * @param string|null $email The shopper's email, hashed before anything is looked up and never kept.
     * @return list<CustomerDataItem>
     * @throws CustomerDataRequestFailedException When the records could not be read.
     */
    public function export(array $references, array $opportunityIds = [], #[\SensitiveParameter] ?string $email = null): array;

    /**
     * @param list<CustomerReference> $references
     * @param list<int> $opportunityIds Opportunities named directly, by a merchant who knows them.
     * @param string|null $email The shopper's email, hashed before anything is looked up and never kept.
     * @throws CustomerDataRequestFailedException When the request could not be carried out at all.
     */
    public function erase(array $references, array $opportunityIds = [], #[\SensitiveParameter] ?string $email = null): CustomerErasureReport;

    /**
     * Where the records live: {@see STORED_LOCALLY} or {@see STORED_IN_CLOUD}.
     */
    public function storage(): string;
}
