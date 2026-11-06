<?php

namespace Siren\Coupons\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Commerce\Events\EarlierSaleCouponsIdentified;
use Siren\Coupons\Core\Tasks\ImportEarlierSaleCouponUses;
use Siren\Coupons\Database\Service\UpgradeRoutines\QueueEarlierSaleCouponUses;
use Siren\Coupons\Service\Handlers\HandleImportEarlierSaleCouponUses;
use Siren\Coupons\Service\Listeners\RecordEarlierSaleCouponUses;
use Siren\Coupons\Database\Service\Listeners\RestartEarlierSaleCouponUses;
use Siren\Coupons\Database\Service\Listeners\ResumeEarlierSaleCouponUses;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastoreHandler;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastoreHandler;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastoreHandler;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastoreHandler;
use Siren\Coupons\Database\Service\Datastores\Coupon\CouponDatabaseDatastoreHandler;
use Siren\Coupons\Database\Service\Datastores\CouponIdentity\CouponIdentityDatabaseDatastoreHandler;
use Siren\Coupons\Database\Service\Datastores\CouponMergeSuggestion\CouponMergeSuggestionDatabaseDatastoreHandler;
use Siren\Coupons\Database\Service\Datastores\CouponUse\CouponUseDatabaseDatastoreHandler;
use Siren\Coupons\Database\Service\Listeners\RegisterCouponsExpectedTables;
use Siren\Coupons\Database\Service\Listeners\RegisterCouponRecordsStatus;
use Siren\Coupons\Database\Service\UpgradeRoutines\CreateCouponTables;
use Siren\Coupons\Service\Listeners\MirrorCouponAliasWrites;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Coupons\Database\Service\UpgradeRoutines\ImportCouponAliases;
use Siren\Coupons\Service\Listeners\RegisterCouponRecordKind;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Coupons stored in their own tables: the Service half of their database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates, HasControllers, HasTaskHandlers
{
    public function getClassDefinitions(): array
    {
        return [
            CouponDatabaseDatastoreHandler::class => CouponDatastoreHandler::class,
            CouponIdentityDatabaseDatastoreHandler::class => CouponIdentityDatastoreHandler::class,
            // An earlier sale takes an open cart use only while no other
            // sale has, in one conditional UPDATE.
            CouponUseDatabaseDatastoreHandler::class => [CouponUseDatastoreHandler::class, \Siren\Coupons\Core\Interfaces\OpenCouponUseClaim::class],
            CouponMergeSuggestionDatabaseDatastoreHandler::class => CouponMergeSuggestionDatastoreHandler::class,
            // Where coupon records are kept, a coupon use finds its
            // collaborator through them, at the store it happened. Siren
            // Cloud replaces the store context with the connected one.
            \Siren\Coupons\Core\Locators\CollaboratorFromCouponRecord::class => \Siren\Engagements\Core\Interfaces\CouponCodeLocator::class,
            \Siren\Coupons\Core\Services\RecordCouponCodeHolder::class => \Siren\Engagements\Core\Interfaces\CouponCodeHolder::class,
            \Siren\Coupons\Core\Services\StandaloneCouponMatchContext::class => \Siren\Coupons\Core\Interfaces\CouponMatchContext::class,
            // A store's coupon panel links through the coupon records.
            \Siren\Coupons\Service\Services\RecordCouponCodeBinding::class => \Siren\Engagements\Core\Services\CouponCodeBinding::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterCouponsExpectedTables::class,
            ],
            // Coupons kept in this install's own tables are a kind of store
            // record. A site that reads its records from Siren Cloud has no
            // coupon tables, keeps no coupon records, and registers nothing.
            \Siren\Vendor\PHPNomad\Core\Events\Ready::class => [
                \Siren\Coupons\Database\Service\Listeners\RegisterCouponCodesAdminMenu::class,
                // A daily check that the earlier coupon uses import finishes.
                ResumeEarlierSaleCouponUses::class,
            ],
            \Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\RegisterCollaboratorCouponsField::class],
            \Siren\Fields\Core\Events\FieldStrategyRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\RegisterCouponFieldStrategies::class],
            \Siren\Recipes\Core\Events\RecipeCollaboratorCouponsRequested::class => [\Siren\Coupons\Service\Listeners\LinkRecipeCollaboratorCoupons::class],
            \Siren\Recipes\Core\Events\RecipeCollaboratorCouponsExportRequested::class => [\Siren\Coupons\Service\Listeners\AddCouponsToRecipeExport::class],
            // A recipe's preview says which of its coupon codes a store has
            // sent, which wait for one, and which credit someone else.
            \Siren\Recipes\Core\Events\RecipePreviewRequested::class => [\Siren\Coupons\Service\Listeners\AddCouponStatesToRecipePreview::class],
            StoreRecordKindRegistryInitiated::class => [
                RegisterCouponRecordKind::class,
            ],
            // Until the switch, every coupon alias write is also written to
            // the coupon records kept here.
            // A code that gets a holder has its earlier sales read again.
            RecordCreated::class => [MirrorCouponAliasWrites::class, RestartEarlierSaleCouponUses::class],
            RecordUpdated::class => [MirrorCouponAliasWrites::class, RestartEarlierSaleCouponUses::class],
            RecordDeleted::class => [MirrorCouponAliasWrites::class],
            // The Tools page checks that every coupon code has its record.
            StatusReportRequested::class => [RegisterCouponRecordsStatus::class],
            // What each store reports about its coupons becomes their identities.
            \Siren\Commerce\Events\CouponCreated::class => [\Siren\Coupons\Service\Listeners\RecordStoreCouponChanges::class],
            \Siren\Commerce\Events\CouponUpdated::class => [\Siren\Coupons\Service\Listeners\RecordStoreCouponChanges::class],
            \Siren\Commerce\Events\CouponDeleted::class => [\Siren\Coupons\Service\Listeners\RecordStoreCouponChanges::class],
            \Siren\Commerce\Events\CouponsImported::class => [\Siren\Coupons\Service\Listeners\RecordStoreCouponChanges::class],
            \Siren\Jobs\Core\Events\JobExecutorRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\RegisterCouponJobExecutors::class],
            // Each coupon use is recorded against the coupon records, and a
            // recorded sale is linked to the uses of the codes it used.
            \Siren\Commerce\Events\CouponApplied::class => [\Siren\Coupons\Service\Listeners\RecordCouponUse::class],
            \Siren\Commerce\Events\SaleTriggered::class => [\Siren\Coupons\Service\Listeners\LinkSaleToCouponUses::class],
            // A moved store's connector sends the codes its earlier orders
            // used, and Siren Cloud records their uses on the moved sales.
            EarlierSaleCouponsIdentified::class => [RecordEarlierSaleCouponUses::class],
            // Coupons are a note record type with their own feed.
            \Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\Notes\RegisterCouponNoteSources::class],
            \Siren\Notes\Core\Events\NoteSearchRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\Notes\RegisterCouponNoteSearcher::class],
            \Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\Notes\LimitCouponActivityToReachableStores::class],
            \Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated::class => [\Siren\Coupons\Service\Listeners\Notes\RegisterCouponNoteBlueprints::class],
            \Siren\Coupons\Core\Events\CouponsMerged::class => [\Siren\Coupons\Service\Listeners\Notes\CreateNoteForCouponsMerged::class, RestartEarlierSaleCouponUses::class],
            \Siren\Coupons\Core\Events\CouponIdentitySplit::class => [\Siren\Coupons\Service\Listeners\Notes\CreateNoteForCouponIdentitySplit::class],
            // A deleted collaborator's coupons stay, unlinked.
            \Siren\Collaborators\Core\Events\CollaboratorDeleting::class => [\Siren\Coupons\Service\Listeners\UnlinkCouponsOfDeletedCollaborator::class],
        ];
    }

    /**
     * The coupon routes that work on the records kept here: the Coupon
     * codes screen's list and edits, linking a store's coupon, merging,
     * splitting, and merge suggestions.
     */
    public function getControllers(): array
    {
        return [
            \Siren\Coupons\Service\Rest\ListCoupons::class,
            \Siren\Coupons\Service\Rest\AddCoupon::class,
            \Siren\Coupons\Service\Rest\ListCouponStores::class,
            \Siren\Coupons\Service\Rest\LinkCoupon::class,
            \Siren\Coupons\Service\Rest\MergeCoupons::class,
            \Siren\Coupons\Service\Rest\SplitCouponIdentity::class,
            \Siren\Coupons\Service\Rest\ListCouponSuggestions::class,
            \Siren\Coupons\Service\Rest\DismissCouponSuggestion::class,
            // After the fixed paths, so /coupons/suggestions isn't read as an id.
            \Siren\Coupons\Service\Rest\GetCoupon::class,
            \Siren\Coupons\Service\Rest\UpdateCoupon::class,
            \Siren\Coupons\Service\Rest\DeleteCoupon::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            CreateCouponTables::class,
            // Then the coupon codes the install already holds, and then every
            // coupon its store holds.
            ImportCouponAliases::class,
            \Siren\Coupons\Database\Service\UpgradeRoutines\QueueStoreCouponRebuild::class,
            // Then the uses of those codes on the sales recorded before
            // coupon uses were.
            QueueEarlierSaleCouponUses::class,
        ];
    }

    public function getTaskHandlers(): array
    {
        return [
            ImportEarlierSaleCouponUses::class => HandleImportEarlierSaleCouponUses::class,
        ];
    }
}
