<?php

namespace Siren\Products\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductsImported;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Products\Engine\Service\Listeners\LinkSaleLinesToProducts;
use Siren\Products\Engine\Service\Listeners\MirrorProductOwnerMappings;
use Siren\Products\Engine\Service\Listeners\RecordStoreProducts;
use Siren\Products\Engine\Service\Listeners\RemoveDeletedCollaboratorsProductOwners;
use Siren\Products\Engine\Service\Listeners\StampSaleLineOwners;
use Siren\Transactions\Core\Events\TransactionCreateRequested;
use Siren\Transactions\Core\Events\TransactionLinesRecorded;

/**
 * The Products engine's Service layer: the listeners that record every
 * store's product events, name and link sale lines' products and owners,
 * and keep products' owners in step with the owner mappings still written.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ProductCreated::class => RecordStoreProducts::class,
            ProductUpdated::class => RecordStoreProducts::class,
            ProductDeleted::class => RecordStoreProducts::class,
            ProductsImported::class => RecordStoreProducts::class,
            // Every sale's lines take their products' owners before they are stored.
            TransactionCreateRequested::class => StampSaleLineOwners::class,
            // Every sale line that names a product links to it.
            TransactionLinesRecorded::class => LinkSaleLinesToProducts::class,
            // Owners written as mappings, by any writer, reach the product.
            RecordCreated::class => MirrorProductOwnerMappings::class,
            RecordUpdated::class => MirrorProductOwnerMappings::class,
            RecordDeleted::class => MirrorProductOwnerMappings::class,
            CollaboratorDeleted::class => RemoveDeletedCollaboratorsProductOwners::class,
        ];
    }
}
