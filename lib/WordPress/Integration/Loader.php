<?php

namespace Siren\WordPress\Integration;

use Siren\Vendor\PHPNomad\Auth\Events\UserLoggedIn;
use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy as FetchStrategyInterface;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\FetchStrategy as WordPressFetchStrategy;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Update\Interfaces\StoredVersionDatastore;
use Siren\Collaborators\Core\Listeners\SetupCollaboratorAdmin;
use Siren\Docs\Core\Interfaces\DocumentationHttpClient;
use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Listeners\InvalidateOpportunitiesFromSirenUsers;
use Siren\Opportunities\Core\Listeners\ResolveOpportunitiesOnLogin;
use Siren\WordPress\Core\Events\ScriptsInit;
use Siren\WordPress\Core\Listeners\SignupFormInitializer;
use Siren\WordPress\Docs\Strategies\WordPressDocumentationHttpClient;
use Siren\WordPress\Integration\Listeners\EnqueueSubmitFormScripts;
use Siren\WordPress\Integration\Listeners\RegisterBlocks;
use Siren\WordPress\Integration\Listeners\RegisterRoles;
use Siren\WordPress\Integration\Listeners\SetUserPermissions;
use Siren\WordPress\Integration\Listeners\EnqueueReactAdminAssets;
use Siren\WordPress\Integration\Listeners\StripRestRouteParamFromSirenRequests;
use Siren\WordPress\Integration\Listeners\DecodeSirenRestErrorMessages;
use Siren\WordPress\Integration\Strategies\FreePluginData;
use Siren\WordPress\Integration\Strategies\WordPressHttpRequestContext;
use Siren\WordPress\Terms\Interfaces\TermProvider;
use Siren\WordPress\Terms\Strategies\WordPressTermProvider;
use Siren\Recipes\WordPress\Initializer as RecipesWordPressInitializer;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Composition;
use Siren\Core\Packages\Services\PackageInitializers;
use Siren\Core\Support\ShippedCode;

class Loader implements CanSetContainer, HasListeners, HasClassDefinitions, Loadable
{
    use ProvidesPluginAssetVersion;

    use CanLoadInitializers;
    use HasSettableContainer;

    /**
     * Connected mode's packages, by the keys their declarations give. Only
     * the Siren Cloud connector chooses them, so an edition ships neither
     * the packages nor the code they load.
     */
    private const CONNECT = 'connect';
    private const CLOUD_DATASTORES = 'cloud-datastores';
    private const QUEUES = 'queues';
    private const MIGRATION = 'migration';

    /** Whether this is an edition, which clears what connected mode left scheduled. */
    private bool $clearsConnectedModeSchedules = false;

    /**
     * @param Composition $composition The build's choice of packages. The
     *     WordPress layer of each connected-mode package the build chose
     *     loads here.
     */
    public function __construct(Composition $composition)
    {
        $packages = new PackageInitializers($composition);

        $this->initializers = [
            // Distributions run their schedule on admin_init. Essentials and
            // up ship them, Lite does not.
            ...array_map(
                fn(string $initializer) => new $initializer(),
                ShippedCode::only([\Siren\Distributions\WordPress\Initializer::class])
            ),
            new RecipesWordPressInitializer(),
            // Settings: the payout credentials, encrypted with keys kept in
            // wp-config.php.
            new \Siren\WordPress\Configs\Initializer(),
            // WordPress accounts as customer events: sign-in, registration,
            // profile changes and deletion.
            new \Siren\WordPress\Integration\Customers\Initializer(),
            // Upgrades to the opportunities the old sign-in rule set aside.
            new \Siren\WordPress\Integration\Opportunities\Initializer(),
            // The connection to Siren Cloud: the wire format the store
            // forwards events in, the option stores and transport, and
            // connected mode.
            ...$packages->forDomain(self::CONNECT, PackageSlot::Platform),
            // Cloud-backed datastores: the SDK transport, the record cache
            // store and checkout priming.
            ...$packages->forDomain(self::CLOUD_DATASTORES, PackageSlot::Platform),
            // Durable queues: the hourly sweep for anything missed.
            ...$packages->forDomain(self::QUEUES, PackageSlot::Platform),
            // The move to Siren Cloud: the export runner and its channels.
            ...$packages->forDomain(self::MIGRATION, PackageSlot::Platform),
        ];

        // An edition, which chose no connection, clears what connected mode
        // left scheduled on earlier versions. The connector runs all of it.
        $this->clearsConnectedModeSchedules = $packages->forDomain(self::CONNECT, PackageSlot::Platform) === [];
    }

    public function getListeners(): array
    {
        $listeners = [
            UserLoggedIn::class => [
                ResolveOpportunitiesOnLogin::class,
                InvalidateOpportunitiesFromSirenUsers::class
            ],
            Ready::class => [
                SignupFormInitializer::class,
                SetupCollaboratorAdmin::class,
                EnqueueReactAdminAssets::class,
                StripRestRouteParamFromSirenRequests::class,
                // A Siren REST error's message goes out as plain text, though
                // the build escapes it where it is thrown.
                DecodeSirenRestErrorMessages::class,
                // WordPress's personal data export and erase tools, and the
                // suggested privacy policy text.
                \Siren\WordPress\Integration\Listeners\RegisterCustomerPrivacyTools::class,
                // The Customers screen, where customers are provided or kept.
                \Siren\WordPress\Integration\Listeners\RegisterCustomersAdminScreen::class,
                // The daily sweep of old finished jobs.
                \Siren\WordPress\Integration\Listeners\ScheduleJobPruning::class,
            ],
            ScriptsInit::class => [
                EnqueueSubmitFormScripts::class
            ],
            UserPermissionsInitialized::class => [
                RegisterRoles::class,
                SetUserPermissions::class
            ],
            // A poll of a queued "Run now" runs its next pass, since Action
            // Scheduler starts only on an admin page load or a WP-Cron tick.
            \Siren\Jobs\Core\Events\JobPolled::class => \Siren\WordPress\Integration\Listeners\RunPolledJobNow::class,
            \Siren\Utilities\Core\Events\UtilitiesInfoRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressUtilitiesContributor::class,
            \Siren\Utilities\Core\Events\StatusReportRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressStatusContributors::class,
            \Siren\Utilities\Core\Events\RepairActionsRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressRepairActions::class,
            // Overrides the core `displayLabel` opportunity resolver with a WP-resolved customer
            // name (transient, never persisted). Registered after Core → last-writer-wins.
            \Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressOpportunityResolvers::class,
        ];

        if (ShippedCode::has(RegisterBlocks::class)) {
            $listeners[Ready::class][] = RegisterBlocks::class;
        }

        if ($this->clearsConnectedModeSchedules) {
            $listeners[Ready::class][] = \Siren\WordPress\Integration\Listeners\ClearConnectedModeSchedules::class;
        }

        // An edition checks its own connections from its own reports. The
        // connector keeps no report tables, and Siren Cloud checks a
        // connected store's connections.
        if ($this->clearsConnectedModeSchedules) {
            $listeners[Ready::class][] = \Siren\WordPress\Integration\Listeners\ScheduleConnectionHealthCheck::class;
        }

        // An edition prunes its own opportunities daily. The connector reads
        // them from Siren Cloud, which prunes them there.
        if ($this->clearsConnectedModeSchedules) {
            $listeners[Ready::class][] = \Siren\WordPress\Integration\Listeners\ScheduleOpportunityPruning::class;
        }

        // An edition keeps its own engagements table. The connector has none.
        if ($this->clearsConnectedModeSchedules) {
            $listeners[Ready::class][] = \Siren\WordPress\Integration\Listeners\ScheduleTriggerTypeColumnRetry::class;
        }

        // A store that ran Essentials may hold programs that pay in a custom
        // currency. An edition without custom currencies turns them off and
        // says so, rather than pay in another currency.
        if (!ShippedCode::has('Siren\Configs\Service\Datastores\CustomCurrency\StoredCustomCurrencies')) {
            $listeners[\Siren\WordPress\Core\Events\AdminReady::class][] = \Siren\WordPress\Integration\Listeners\TurnOffProgramsInUnknownCurrencies::class;
        }

        // An edition keeps its records in its own tables, so it shows what
        // an upgrade found in them, and retries the tracking code index
        // until it is added. The connector's records are in Siren Cloud,
        // which shows the same notices.
        if ($this->clearsConnectedModeSchedules) {
            $listeners[\Siren\WordPress\Core\Events\AdminReady::class][] = \Siren\WordPress\Integration\Listeners\RetryTrackingCodeIndex::class;
            $listeners[\Siren\WordPress\Core\Events\AdminReady::class][] = \Siren\WordPress\Integration\Listeners\ShowAdminNotices::class;
        }

        // An edition that pays out automatically tells its admins when an
        // automatic payout fails, until every failed payout is dealt with.
        if (ShippedCode::has(\Siren\Fulfillments\Core\Events\PayoutFailed::class)) {
            $listeners[\Siren\Fulfillments\Core\Events\PayoutFailed::class] = \Siren\WordPress\Integration\Listeners\RememberFailedPayouts::class;
            $listeners[\Siren\WordPress\Core\Events\AdminReady::class][] = \Siren\WordPress\Integration\Listeners\ShowFailedPayoutsNotice::class;
        }

        return $listeners;
    }

    public function getClassDefinitions(): array
    {
        $definitions = [
            WordPressFetchStrategy::class => FetchStrategyInterface::class,
            // The collaborator invite sender is NOT bound here: this loader
            // runs before Core, so Core's "no sender configured" default
            // would win. PlatformOverrides re-declares it after everything
            // else has loaded.
            WordPressDocumentationHttpClient::class => DocumentationHttpClient::class,
            Strategies\CookieSetterStrategy::class => CookieSetterStrategy::class,
            WordPressHttpRequestContext::class => HttpRequestContext::class,
            // Must live here, not in EssentialsApplication: the commerce/LMS
            // transaction-detail adapters and factories resolve TermProvider
            // on every order save, and those extensions ship on the free
            // tier too.
            WordPressTermProvider::class => TermProvider::class,
            // The integrations find an order's transaction, its sale and the
            // shopper's opportunity in the store's own records. The Siren
            // Cloud connector's connection replaces all three, since Siren
            // Cloud holds those records there.
            \Siren\Transactions\Core\Services\MappedOrderTransactionLocator::class => \Siren\Transactions\Core\Interfaces\OrderTransactionLocator::class,
            \Siren\Transactions\Core\Services\MappedOrderSaleHistory::class => \Siren\Transactions\Core\Interfaces\OrderSaleHistory::class,
            \Siren\Opportunities\Service\Services\LocalShopperOpportunityLocator::class => \Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator::class,
            \Siren\WordPress\Integration\Services\WordPressColumnAdditionStrategy::class => \Siren\Core\Interfaces\ColumnAdditionStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressUniqueIndexSyncStrategy::class => \Siren\Core\Interfaces\UniqueIndexSyncStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressRunningJobClaimBackfill::class => \Siren\Jobs\Core\Interfaces\RunningJobClaimBackfill::class,
            \Siren\WordPress\Integration\Services\WordPressAtomicIncrementStrategy::class => \Siren\Core\Interfaces\AtomicIncrementStrategy::class,
            // The conditional writes the activity rollup and the condition set spells make, one statement each.
            \Siren\WordPress\Integration\Services\WordPressConditionalUpdateStrategy::class => \Siren\Core\Interfaces\ConditionalUpdateStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressConditionalDeleteStrategy::class => \Siren\Core\Interfaces\ConditionalDeleteStrategy::class,
            // Keeps the activity rollup from counting one engagement or reward twice.
            \Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\WordPressObjectCacheIdempotencyStore::class => \Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore::class,
            \Siren\WordPress\Integration\Services\WordPressSqlStatementStrategy::class => \Siren\Core\Interfaces\SqlStatementStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressSetIfNullStrategy::class => \Siren\Core\Interfaces\SetIfNullStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressSetIfEqualsStrategy::class => \Siren\Core\Interfaces\SetIfEqualsStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressSetColumnsIfEqualsStrategy::class => \Siren\Core\Interfaces\SetColumnsIfEqualsStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressMetricRecordStatementStrategy::class => \Siren\Core\Interfaces\MetricRecordStatementStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressDeleteWhereInStrategy::class => \Siren\Core\Interfaces\DeleteWhereInStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressSetWhereNullInStrategy::class => \Siren\Core\Interfaces\SetWhereNullInStrategy::class,
            \Siren\WordPress\Integration\Services\WordPressInsertIgnoringDuplicatesStrategy::class => \Siren\Core\Interfaces\InsertIgnoringDuplicatesStrategy::class,
            // WordPress owns the database connection and its transactions, so
            // a unit of work runs its writes directly here, as they always ran.
            \Siren\Core\Services\PassthroughUnitOfWork::class => \Siren\Core\Interfaces\UnitOfWork::class,
            // The whole install is one store, and its active extensions say
            // which kinds of store records it provides. It has no
            // integration preview.
            \Siren\WordPress\Integration\Services\BuildEdition::class => \Siren\Engagements\Core\Interfaces\InstalledEdition::class,
            \Siren\StoreRecords\Service\Services\ActiveExtensionFeatures::class => [\Siren\StoreRecords\Core\Interfaces\PropertyFeatureSource::class, \Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource::class],
            \Siren\StoreRecords\Service\Services\NoIntegrationPreview::class => \Siren\StoreRecords\Core\Interfaces\IntegrationPreview::class,
            \Siren\StoreRecords\Service\Services\EveryPropertyReachable::class => \Siren\StoreRecords\Core\Interfaces\ReachableProperties::class,
            // No API keys here, and the coupon routes ask for an admin.
            \Siren\Coupons\Service\Services\AnyCallerReadsStoreCreditCodes::class => \Siren\Coupons\Core\Interfaces\StoreCreditCodeAccess::class,
            \Siren\StoreRecords\Service\Services\SingleStoreNames::class => \Siren\StoreRecords\Core\Interfaces\StoreNames::class,
            // One store, so every product is visible and no request is pinned.
            \Siren\Products\Service\Services\UnscopedProductProperties::class => \Siren\Products\Core\Interfaces\ProductPropertyScope::class,
            // One store, so its Property scope stays as it starts: no
            // Property to stamp and every row readable. Core services that
            // also run in Siren Cloud still need one, such as the one that
            // records customers from account and store events.
            \Siren\Properties\Service\Providers\DefaultPropertyContextProvider::class => [
                \Siren\Properties\Core\Interfaces\PropertyContextProvider::class,
                \Siren\Properties\Core\Interfaces\RecordReadRestrictions::class,
            ],
            // Datastores read through this service. With a persistent object
            // cache, an entry can be dropped by another request between the
            // "is it cached" check and the read. This treats that as a miss.
            \Siren\Cache\Services\MissTolerantCacheableService::class => \Siren\Vendor\PHPNomad\Cache\Services\CacheableService::class,
        ];

        $definitions[FreePluginData::class] = [
            \Siren\Core\Interfaces\VersionProvider::class,
            StoredVersionDatastore::class
        ];

        return $definitions;
    }

    /**
     * A quirk of WordPress is that we don't have a guarantee that setcookie will work.
     * To work around this, we fallback to enqueuing a script when setcookie fails.
     * This function enqueues the script in cases where cookies were attempted to be set, and were captured because it
     * failed.
     *
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Di\Exceptions\DiException
     */
    protected function maybeEnqueueTrackingScript()
    {
        $cookieSetter = $this->container->get(CookieSetterStrategy::class);

        if (method_exists($cookieSetter, 'getCookies')) {
            wp_register_script(
                'siren_set_cookie_script',
                plugin_dir_url(__FILE__) . 'src/tracking.js',
                [],
                $this->getPluginAssetVersion(),
                false
            );

            if (!empty($cookieSetter->getCookies())) {

                wp_localize_script('siren_set_cookie_script', 'sirenAffiliatesCookieData', $cookieSetter->getCookies());

                wp_enqueue_script('siren_set_cookie_script');
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function load(): void
    {
        $this->loadInitializers();
        add_action('wp_enqueue_scripts', fn() => $this->maybeEnqueueTrackingScript());
    }
}
