<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy as JwtStrategyInterface;
use Siren\Vendor\PHPNomad\Auth\Interfaces\PlatformContextProvider;
use Siren\Vendor\PHPNomad\Auth\Strategies\JwtStrategy;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasCacheKeyPrefix;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasDefaultTtl;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Translations\Interfaces\HasTextDomain;
use Siren\Vendor\PHPNomad\Update\Events\PlatformUpdateRequested;
use Siren\Extensions\Core\Events\ExtensionInit;
use Siren\Roles\Strategies\SirenUserLocatorStrategy as ManagerLocatorStrategyInterface;
use Siren\Roles\Strategies\SirenUserValidationStrategy as SirenUserValidationStrategyInterface;
use Siren\WordPress\Core\Events\AdminReady;
use Siren\WordPress\Core\Events\ScriptsInit;
use Siren\WordPress\Core\Events\StylesInit;
use Siren\WordPress\Core\Listeners\MapCollaboratorToUser;
use Siren\WordPress\Core\Listeners\MaybeUpdatePlatform;
use Siren\WordPress\Core\Listeners\SetCollaboratorRole;
use Siren\WordPress\Core\Listeners\UpdateServices;
use Siren\WordPress\Core\Listeners\RememberDispatchedRestRoute;
use Siren\WordPress\Core\Listeners\UpdateUserCapabilities;
use Siren\Core\Support\ShippedCode;
use Siren\WordPress\Core\Middlewares\WordPressIngestionAuthMiddleware;
use Siren\WordPress\Core\Providers\WordPressPluginConfigProvider;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider as TenantColumnProviderInterface;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy as TenantScopingStrategyInterface;
use Siren\Organizations\Core\Interfaces\TenantContextProvider as TenantContextProviderInterface;
use Siren\Organizations\Service\Providers\NullTenantColumnProvider;
use Siren\Organizations\Core\Services\NullTenantContextProvider;
use Siren\Organizations\Service\Strategies\NullTenantScopingStrategy;
use Siren\Events\Core\Interfaces\EventIngestionAuthMiddleware;
use Siren\Events\Core\Interfaces\EventIngestionRateLimitMiddleware;
use Siren\Events\Core\Interfaces\EventIngestionScopeMiddleware;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Core\Interfaces\PlatformInstaller;
use Siren\WordPress\Core\Listeners\RegisterDelayedTaskDispatcher;
use Siren\Core\Services\PlatformInstallerService;
use Siren\Events\Service\Providers\NullEventIngestionRateLimitMiddleware;
use Siren\Events\Service\Providers\NullEventIngestionScopeMiddleware;

final class Initializer implements HasClassDefinitions, HasEventBindings, HasListeners
{
    use CanLoadInitializers;
    use HasSettableContainer;

    /**
     * WordPress can run the init hook more than once, so we need to track when it happens and ensure ready only runs
     * one time.
     *
     * @var bool
     */
    private static bool $initRan = false;

    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        $definitions = [
            WordPressPluginConfigProvider::class => [
                HasTextDomain::class,
                HasRestNamespace::class,
                HasLocalDatabasePrefix::class,
                HasCacheKeyPrefix::class,
                HasDefaultTtl::class,
                PlatformContextProvider::class,
            ],
            InheritedPathResolver::class => [
                CanResolvePaths::class,
                CanResolveUrls::class
            ],
            SirenUserLocatorStrategy::class => ManagerLocatorStrategyInterface::class,
            SirenUserValidationStrategy::class => SirenUserValidationStrategyInterface::class,
            JwtStrategy::class => JwtStrategyInterface::class,
            NullTenantColumnProvider::class => TenantColumnProviderInterface::class,
            \Siren\Properties\Service\Providers\NullPropertyColumnProvider::class => \Siren\Properties\Core\Interfaces\PropertyColumnProvider::class,
            NullTenantScopingStrategy::class => TenantScopingStrategyInterface::class,
            // One site is one tenant, org 0. The money flip names its org in its event.
            NullTenantContextProvider::class => TenantContextProviderInterface::class,
            // WordPress signs no tracking values. Cloud signs the one it hands a connected site.
            \Siren\Opportunities\Core\Providers\NoTrackingTokenSecrets::class => \Siren\Opportunities\Core\Interfaces\TrackingTokenSecretProvider::class,
            // Every mapped collaborator holds the collaborator role. Plus and
            // Pro replace it (docs/architecture/enrollers-buyers.md).
            \Siren\WordPress\Core\Services\EveryCollaboratorHoldsRole::class => \Siren\WordPress\Core\Interfaces\CollaboratorRolePolicy::class,
            // Nothing on the free edition or Essentials hears a money flip,
            // so a membership write opens no sweep. Plus and Pro bind the
            // flip back (docs/architecture/enrollers-buyers.md).
            \Siren\WordPress\Core\Services\WordPressKeepsNoMoneyFlips::class => \Siren\Programs\Core\Services\MoneyFlipMembershipObserver::class,
        ];

        // POST /event/{slug} records sales and refunds, so every event on it
        // needs a signed-in user who may record transactions. Application
        // passwords cover headless frontends. Browsers record visits on
        // POST /track/visit. Only the builds that ship event ingestion, which
        // these middlewares stand in for, have its contracts to bind.
        if (ShippedCode::has(EventIngestionAuthMiddleware::class)) {
            $definitions += [
                WordPressIngestionAuthMiddleware::class => EventIngestionAuthMiddleware::class,
                NullEventIngestionRateLimitMiddleware::class => EventIngestionRateLimitMiddleware::class,
                NullEventIngestionScopeMiddleware::class => EventIngestionScopeMiddleware::class,
            ];
        }

        return $definitions + [
            \Siren\Collaborators\Core\Services\NullSignupFormTenantBinding::class => \Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding::class,
            // Siren Cloud's setup makes site check codes. A site has none.
            \Siren\Inbound\Core\Services\NullSiteCheckVisits::class => \Siren\Inbound\Core\Interfaces\SiteCheckVisits::class,
            PlatformInstallerService::class => PlatformInstaller::class,
            ActionSchedulerDelayedTaskStrategy::class => DelayedTaskStrategy::class,
        ];
    }

    /** @inheritDoc */
    public function getEventBindings(): array
    {
        return [
            ExtensionInit::class => 'plugins_loaded',
            AdminReady::class => 'admin_init',
            ScriptsInit::class => 'wp_enqueue_scripts',
            StylesInit::class => 'wp_enqueue_styles',
            Ready::class => [
                ['action' => 'init', 'transformer' => function () {
                    $ready = null;

                    if (!self::$initRan) {
                        $ready = new Ready();
                        self::$initRan = true;
                    }

                    return $ready;
                }]
            ],
        ];
    }

    public function getListeners(): array
    {
        return [
            Ready::class => [
                UpdateUserCapabilities::class,
                RememberDispatchedRestRoute::class,
                RegisterDelayedTaskDispatcher::class,
            ],
            RecordCreated::class => [
                MapCollaboratorToUser::class
            ],
            // An invited person is mapped once they accept.
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated::class => MapCollaboratorToUser::class,
            UserPermissionsInitialized::class => [
                SetCollaboratorRole::class
            ],
            PlatformUpdateRequested::class => UpdateServices::class,
            ExtensionInit::class => MaybeUpdatePlatform::class
        ];
    }
}
