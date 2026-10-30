<?php

namespace Siren\Customers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Registries\CustomerDataSourceRegistry;

/**
 * The customer data source registry is being filled.
 *
 * A domain that keeps something about a shopper listens for this and adds
 * its {@see CustomerDataSource}, so export and erasure reach it.
 */
final class CustomerDataSourceRegistryInitiated implements Event
{
    public function __construct(private readonly CustomerDataSourceRegistry $registry)
    {
    }

    public function addSource(CustomerDataSource $source): void
    {
        $this->registry->set($source::getId(), fn(): CustomerDataSource => $source);
    }

    public function deleteSource(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'customer_data_source_registry_initiated';
    }
}
