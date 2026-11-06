<?php

namespace Siren\Inbound\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Extensions\Core\Interfaces\ExtensionStorageService;
use Siren\Inbound\Core\Events\InboundSourceRegistryInitiated;
use Siren\Inbound\Core\Datastores\InboundHeldOrder\Interfaces\InboundHeldOrderDatastore;
use Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore;
use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Tasks\SettleExpiredHeldOrders;
use Siren\Inbound\Service\Datastores\InboundConnectionRecord\InboundConnectionRecordDatabaseDatastoreHandler;
use Siren\Inbound\Core\Datastores\InboundConnectionRecord\Interfaces\InboundConnectionRecordDatastore;
use Siren\Inbound\Service\Datastores\InboundHeldOrder\InboundHeldOrderDatabaseDatastoreHandler;
use Siren\Inbound\Service\Datastores\InboundPendingAlias\InboundPendingAliasDatabaseDatastoreHandler;
use Siren\Inbound\Core\Datastores\InboundPendingAlias\Interfaces\InboundPendingAliasDatastore;
use Siren\Inbound\Service\Listeners\ApplyPendingOrderAliases;
use Siren\Inbound\Service\Listeners\ReplayPendingRefunds;
use Siren\Inbound\Service\Datastores\InboundPendingRefund\InboundPendingRefundDatabaseDatastoreHandler;
use Siren\Inbound\Core\Datastores\InboundPendingRefund\Interfaces\InboundPendingRefundDatastore;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Transactions\Core\Events\TransactionLinesRecorded;
use Siren\Inbound\Service\Datastores\InboundTestDelivery\InboundTestDeliveryDatabaseDatastoreHandler;
use Siren\Inbound\Service\Handlers\HandleSettleExpiredHeldOrders;
use Siren\Inbound\Service\Listeners\LeaveOutForeignCurrencyLines;
use Siren\Inbound\Service\Listeners\RegisterCoreInboundSources;
use Siren\Inbound\Service\Listeners\RegisterInboundNoteBlueprints;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Inbound\Service\Rest\ClearInboundTestDeliveries;
use Siren\Inbound\Service\Rest\ConfigureInboundConnection;
use Siren\Inbound\Service\Rest\DisableInboundConnection;
use Siren\Inbound\Service\Rest\ClearPropertyTestDeliveries;
use Siren\Inbound\Service\Rest\ConfigurePropertyIntegration;
use Siren\Inbound\Service\Rest\ListPropertyTestDeliveries;
use Siren\Inbound\Service\Rest\DisablePropertyIntegration;
use Siren\Inbound\Service\Rest\GetInboundConnection;
use Siren\Inbound\Service\Rest\GetPropertyIntegration;
use Siren\Inbound\Service\Rest\StartInboundSetup;
use Siren\Inbound\Service\Rest\StartPropertyIntegrationSetup;
use Siren\Inbound\Service\Rest\ListCouponCodes;
use Siren\Inbound\Service\Rest\ListInboundTestDeliveries;
use Siren\Inbound\Service\Rest\ListProductOwnerCandidates;
use Siren\Inbound\Service\Rest\ListProductOwners;
use Siren\Inbound\Service\Rest\ReceiveInboundWebhook;
use Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim;
use Siren\Inbound\Service\Rest\RecordStorefrontVisit;
use Siren\Inbound\Service\Rest\DeleteTestSale;
use Siren\Inbound\Service\Rest\DeleteTestSales;
use Siren\Inbound\Service\Rest\GetTestSales;
use Siren\Inbound\Service\Rest\RemoveCouponCode;
use Siren\Inbound\Service\Rest\SendTestSale;
use Siren\Inbound\Service\Rest\SetCouponCode;
use Siren\Inbound\Service\Rest\SetProductOwners;
use Siren\Inbound\Service\Services\DefaultCommerceMappingService;
use Siren\Transactions\Core\Events\RevenueLinesSelected;

/**
 * Service layer initializer for the Inbound domain.
 *
 * Registers the inbound webhook receiving endpoint, the public storefront
 * visit and order claim endpoints, the connection management endpoints, the
 * product owner endpoints, the coupon code endpoints, the core source registrations, and the handler
 * for the sweep that settles held orders whose hold ended unclaimed.
 *
 * Binds only domain-internal services: the CommerceMappingService the generic
 * sources drive, the datastore test-mode deliveries are recorded in, and the
 * datastore paid orders are held in until an order claim arrives, and the
 * datastore an order's alias is kept in when it arrives before the order. The
 * platform-specific seams (InboundRequestAuthMiddleware, StorefrontVisitGuard,
 * InboundUrlProvider)
 * are intentionally NOT bound here: the platform initializer
 * loads earlier and owns them, and binding defaults would overwrite it (container
 * bindings are last-write-wins). Neither domain binding has a platform
 * counterpart, so both are safe to declare.
 *
 * Only Siren Cloud loads this domain, so it also carries the rules that make
 * Cloud's commerce sources pay as WordPress pays: it declares the Cloud
 * commerce extension, which supports renewals, and it leaves out the lines of
 * an order in a currency a program does not pay in.
 *
 * @see \Siren\SaaS\SaaSInitializer For the SaaS bindings.
 * @see \Siren\Inbound\Service\CloudCommerceExtension
 * @see \Siren\Inbound\Service\Listeners\LeaveOutForeignCurrencyLines
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasTaskHandlers, Loadable
{
    use HasSettableContainer;

    /**
     * The SaaS schedule dispatches the held order sweep.
     *
     * @see \Siren\SaaS\Inbound\HeldOrderExpirySchedule
     */
    public function getTaskHandlers(): array
    {
        return [
            SettleExpiredHeldOrders::class => HandleSettleExpiredHeldOrders::class,
        ];
    }

    /**
     * Gets the class definitions (interface to implementation bindings).
     *
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getClassDefinitions(): array
    {
        return [
            DefaultCommerceMappingService::class => CommerceMappingService::class,
            InboundTestDeliveryDatabaseDatastoreHandler::class => InboundTestDeliveryDatastore::class,
            InboundHeldOrderDatabaseDatastoreHandler::class => InboundHeldOrderDatastore::class,
            InboundPendingAliasDatabaseDatastoreHandler::class => InboundPendingAliasDatastore::class,
            InboundPendingRefundDatabaseDatastoreHandler::class => InboundPendingRefundDatastore::class,
            InboundConnectionRecordDatabaseDatastoreHandler::class => InboundConnectionRecordDatastore::class,
            // Reads a store's home page to learn which store it is.
            \Siren\Http\Service\Strategies\GuardedCurlPageReader::class => \Siren\Http\Core\Interfaces\OutboundPageReader::class,
            \Siren\Inbound\Service\Datastores\InboundDeliveryReceipt\InboundDeliveryReceiptDatabaseDatastoreHandler::class => \Siren\Inbound\Core\Datastores\InboundDeliveryReceipt\Interfaces\InboundDeliveryReceiptDatastore::class,
            // One-time check codes and what each one saw.
            \Siren\Inbound\Service\Datastores\SiteCheck\SiteCheckDatabaseDatastoreHandler::class => \Siren\Inbound\Core\Datastores\SiteCheck\Interfaces\SiteCheckDatastore::class,
            \Siren\Inbound\Service\Services\SiteCheckService::class => \Siren\Inbound\Core\Interfaces\SiteCheckVisits::class,
            // A source's plain product owners count only while one Property has it.
            \Siren\Inbound\Service\Services\InboundPlainProductOwnersFallback::class => \Siren\EventForwarding\Core\Services\PlainProductOwnersFallback::class,
        ];
    }

    /**
     * Gets the REST controllers for this domain.
     *
     * @return array<class-string>
     */
    public function getControllers(): array
    {
        return [
            ReceiveInboundWebhook::class,
            RecordStorefrontVisit::class,
            RecordStorefrontOrderClaim::class,
            GetInboundConnection::class,
            StartInboundSetup::class,
            ConfigureInboundConnection::class,
            DisableInboundConnection::class,
            GetPropertyIntegration::class,
            StartPropertyIntegrationSetup::class,
            ConfigurePropertyIntegration::class,
            \Siren\Inbound\Service\Rest\SetInboundStoreAddress::class,
            \Siren\Inbound\Service\Rest\SetPropertyStoreAddress::class,
            DisablePropertyIntegration::class,
            ListPropertyTestDeliveries::class,
            ClearPropertyTestDeliveries::class,
            ListInboundTestDeliveries::class,
            ClearInboundTestDeliveries::class,
            ListProductOwners::class,
            ListProductOwnerCandidates::class,
            SetProductOwners::class,
            ListCouponCodes::class,
            SetCouponCode::class,
            RemoveCouponCode::class,
            // A test sale, so a merchant can watch Siren work before a store is connected.
            SendTestSale::class,
            GetTestSales::class,
            DeleteTestSales::class,
            DeleteTestSale::class,
        ];
    }

    /**
     * Gets the event listeners for this domain.
     *
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getListeners(): array
    {
        return [
            InboundSourceRegistryInitiated::class => RegisterCoreInboundSources::class,
            RevenueLinesSelected::class => LeaveOutForeignCurrencyLines::class,
            // An alias that arrived before its order is applied once the order is recorded.
            TransactionLinesRecorded::class => ApplyPendingOrderAliases::class,
            // A refund that arrived before its order is decided once the sale is complete.
            TransactionCompleted::class => ReplayPendingRefunds::class,
            NoteBlueprintRegistryInitiated::class => RegisterInboundNoteBlueprints::class,
            // A shopper's erasure reaches held orders and test deliveries.
            \Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated::class => \Siren\Inbound\Service\Listeners\RegisterInboundCustomerData::class,
            // The visits and engagements a test opens are kept for deleting the test data.
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated::class => \Siren\Inbound\Service\Listeners\RememberTestRecords::class,
            // A deleted test sale's link comes off the Test mode tab's log.
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted::class => \Siren\Inbound\Service\Listeners\UnlinkDeletedTestSales::class,
        ];
    }

    /**
     * Declares the Cloud commerce extension, so the conversion types it supports are offered.
     */
    public function load(): void
    {
        $this->container->get(ExtensionStorageService::class)->add(
            CloudCommerceExtension::getId(),
            fn() => new CloudCommerceExtension()
        );
    }
}
