<?php

namespace Siren\Products\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Products\Database\Service\Datastores\Product\ProductsTable;
use Siren\Products\Database\Service\Datastores\ProductIdentity\ProductIdentitiesTable;
use Siren\Products\Database\Service\Datastores\ProductMergeSuggestion\ProductMergeSuggestionsTable;
use Siren\Products\Database\Service\Datastores\ProductOwner\ProductOwnersTable;
use Siren\Products\Database\Service\Datastores\TransactionDetailProduct\TransactionDetailProductsTable;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Contributes the product tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterProductsExpectedTables implements CanHandle
{
    /**
     * The status report checks tables themselves, so it takes the tables.
     */
    public function __construct(
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected ProductsTable $products,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected ProductIdentitiesTable $identities,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected ProductOwnersTable $owners,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected TransactionDetailProductsTable $saleLinks,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected ProductMergeSuggestionsTable $suggestions,
    ) {
    }

    /**
     * @param ExpectedTablesRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addTable($this->products);
        $event->addTable($this->identities);
        $event->addTable($this->owners);
        $event->addTable($this->saleLinks);
        $event->addTable($this->suggestions);
    }
}
