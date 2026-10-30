<?php

namespace Siren\Products\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Products\Service\Listeners\RegisterProductJobExecutors;
use Siren\Products\Core\Datastores\Product\ProductDatastore;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore as ProductDatastoreInterface;
use Siren\Products\Core\Datastores\ProductIdentity\ProductIdentityDatastore;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore as ProductIdentityDatastoreInterface;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\ProductMergeSuggestionDatastore;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastore as ProductMergeSuggestionDatastoreInterface;
use Siren\Products\Core\Datastores\ProductOwner\ProductOwnerDatastore;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore as ProductOwnerDatastoreInterface;
use Siren\Products\Core\Datastores\TransactionDetailProduct\TransactionDetailProductDatastore;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore as TransactionDetailProductDatastoreInterface;

/**
 * The Products contracts package's Service layer: the datastores, over
 * whichever handlers the build's storage package binds, and the product
 * import job, which every build that has store integrations can run.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            ProductDatastore::class => ProductDatastoreInterface::class,
            ProductIdentityDatastore::class => ProductIdentityDatastoreInterface::class,
            ProductOwnerDatastore::class => ProductOwnerDatastoreInterface::class,
            TransactionDetailProductDatastore::class => TransactionDetailProductDatastoreInterface::class,
            ProductMergeSuggestionDatastore::class => ProductMergeSuggestionDatastoreInterface::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            JobExecutorRegistryInitiated::class => RegisterProductJobExecutors::class,
        ];
    }
}
