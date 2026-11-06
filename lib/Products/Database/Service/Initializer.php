<?php

namespace Siren\Products\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastoreHandler;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastoreHandler;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastoreHandler;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastoreHandler;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastoreHandler;
use Siren\Products\Database\Service\Datastores\Product\ProductDatabaseDatastoreHandler;
use Siren\Products\Database\Service\Datastores\ProductIdentity\ProductIdentityDatabaseDatastoreHandler;
use Siren\Products\Database\Service\Datastores\ProductMergeSuggestion\ProductMergeSuggestionDatabaseDatastoreHandler;
use Siren\Products\Database\Service\Datastores\ProductOwner\ProductOwnerDatabaseDatastoreHandler;
use Siren\Products\Database\Service\Datastores\TransactionDetailProduct\TransactionDetailProductDatabaseDatastoreHandler;
use Siren\Products\Database\Service\Listeners\RegisterProductsExpectedTables;
use Siren\Products\Database\Service\UpgradeRoutines\CreateProductTables;
use Siren\Products\Database\Service\UpgradeRoutines\ImportProductRecords;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Products stored in their own tables: the Service half of their database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates, HasControllers
{
    public function getClassDefinitions(): array
    {
        return [
            ProductDatabaseDatastoreHandler::class => ProductDatastoreHandler::class,
            ProductIdentityDatabaseDatastoreHandler::class => ProductIdentityDatastoreHandler::class,
            ProductOwnerDatabaseDatastoreHandler::class => ProductOwnerDatastoreHandler::class,
            TransactionDetailProductDatabaseDatastoreHandler::class => TransactionDetailProductDatastoreHandler::class,
            ProductMergeSuggestionDatabaseDatastoreHandler::class => ProductMergeSuggestionDatastoreHandler::class,
            // Where product records are kept, a product screen reads them here.
            \Siren\Products\Service\Services\LocalProductListingReader::class => \Siren\Products\Core\Interfaces\ProductListingReader::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterProductsExpectedTables::class,
            ],
            // A product is a record notes link to, with its own activity.
            \Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated::class => \Siren\Products\Service\Listeners\RegisterProductNotes::class,
            \Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated::class => \Siren\Products\Service\Listeners\RegisterProductNotes::class,
            \Siren\Products\Core\Events\ProductOwnersReplaced::class => \Siren\Products\Service\Listeners\CreateNotesForProductOwnersReplaced::class,
            // Products are a kind of store record: suggestions, merges and
            // splits run through the shared services.
            \Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated::class => \Siren\Products\Service\Listeners\RegisterProductRecordKind::class,
            \Siren\Products\Core\Events\ProductsMerged::class => \Siren\Products\Service\Listeners\FollowProductMerges::class,
            \Siren\Products\Core\Events\ProductIdentitySplit::class => \Siren\Products\Service\Listeners\FollowProductMerges::class,
            // A collaborator's fields name the products they earn from.
            \Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated::class => \Siren\Products\Service\Listeners\RegisterOwnedProductsResolver::class,
            // A recipe's products, previewed and applied where product
            // records are kept.
            \Siren\Recipes\Service\Events\RecipeValidationRequested::class => \Siren\Products\Service\Listeners\HandleRecipeProducts::class,
            \Siren\Recipes\Core\Events\RecipePreviewRequested::class => \Siren\Products\Service\Listeners\AddProductsToRecipePreview::class,
            \Siren\Recipes\Core\Events\RecipeApplyRequested::class => \Siren\Products\Service\Listeners\ApplyRecipeProducts::class,
            // An earlier sale's lines move to the variations its store says
            // they sold, on this install or for a store that sends them.
            \Siren\Commerce\Events\SaleLineVariationsIdentified::class => \Siren\Products\Service\Listeners\MoveSaleLinesToVariations::class,
        ];
    }

    /**
     * The product routes, which read and change the products kept here. The
     * listing route comes before the one-product route, so `/products/listing`
     * is never read as a product id.
     */
    public function getControllers(): array
    {
        return [
            \Siren\Products\Service\Rest\ListProducts::class,
            \Siren\Products\Service\Rest\GetProductByListing::class,
            \Siren\Products\Service\Rest\GetProduct::class,
            \Siren\Products\Service\Rest\AddProduct::class,
            \Siren\Products\Service\Rest\RenameProduct::class,
            \Siren\Products\Service\Rest\SetProductOwners::class,
            \Siren\Products\Service\Rest\ListProductMatches::class,
            \Siren\Products\Service\Rest\DismissProductMatch::class,
            \Siren\Products\Service\Rest\PreviewProductMerge::class,
            \Siren\Products\Service\Rest\MergeProducts::class,
            \Siren\Products\Service\Rest\SplitProductListing::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            CreateProductTables::class,
            // After the tables, so the owners and the store's products have
            // somewhere to go.
            ImportProductRecords::class,
            // Variations become products under their parents.
            \Siren\Products\Database\Service\UpgradeRoutines\AddProductListingParents::class,
        ];
    }
}
