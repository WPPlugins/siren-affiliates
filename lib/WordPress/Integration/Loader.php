<?php

namespace Siren\WordPress\Integration;

use Siren\Vendor\PHPNomad\Auth\Events\UserLoggedIn;
use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy as FetchStrategyInterface;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\FetchStrategy as WordPressFetchStrategy;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Update\Interfaces\StoredVersionDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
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
use Siren\WordPress\Integration\Listeners\SendCollaboratorRegistrationForm;
use Siren\WordPress\Integration\Listeners\SetUserPermissions;
use Siren\WordPress\Integration\Listeners\EnqueueReactAdminAssets;
use Siren\WordPress\Integration\Listeners\StripRestRouteParamFromSirenRequests;
use Siren\WordPress\Integration\Strategies\FreePluginData;
use Siren\WordPress\Integration\Strategies\WordPressHttpRequestContext;
use Siren\WordPress\Terms\Interfaces\TermProvider;
use Siren\WordPress\Terms\Strategies\WordPressTermProvider;
use Siren\Distributions\WordPress\Initializer as DistributionsWordPressInitializer;
use Siren\Recipes\WordPress\Initializer as RecipesWordPressInitializer;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

class Loader implements CanSetContainer, HasListeners, HasClassDefinitions, Loadable
{
    use ProvidesPluginAssetVersion;

    use CanLoadInitializers;
    use HasSettableContainer;

    public function __construct()
    {
        $this->initializers = [
            new DistributionsWordPressInitializer(),
            new RecipesWordPressInitializer(),
        ];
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
            ],
            ScriptsInit::class => [
                EnqueueSubmitFormScripts::class
            ],
            UserPermissionsInitialized::class => [
                RegisterRoles::class,
                SetUserPermissions::class
            ],
            CollaboratorAccountReady::class => [
                SendCollaboratorRegistrationForm::class
            ],
            \Siren\Utilities\Core\Events\UtilitiesInfoRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressUtilitiesContributor::class,
            \Siren\Utilities\Core\Events\StatusReportRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressStatusContributors::class,
            \Siren\Utilities\Core\Events\RepairActionsRequested::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressRepairActions::class,
            // Overrides the core `displayLabel` opportunity resolver with a WP-resolved customer
            // name (transient, never persisted). Registered after Core → last-writer-wins.
            \Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated::class => \Siren\WordPress\Integration\Listeners\RegisterWordPressOpportunityResolvers::class,
        ];

        if (class_exists(RegisterBlocks::class)) {
            $listeners[Ready::class][] = RegisterBlocks::class;
        }

        return $listeners;
    }

    public function getClassDefinitions(): array
    {
        $definitions = [
            WordPressFetchStrategy::class => FetchStrategyInterface::class,
            WordPressDocumentationHttpClient::class => DocumentationHttpClient::class,
            Strategies\CookieSetterStrategy::class => CookieSetterStrategy::class,
            WordPressHttpRequestContext::class => HttpRequestContext::class,
            // Must live here, not in EssentialsApplication: the commerce/LMS
            // transaction-detail adapters and factories resolve TermProvider
            // on every order save, and those extensions ship on the free
            // tier too.
            WordPressTermProvider::class => TermProvider::class,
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
        $cookieSetter = InstanceProvider::instance()->get(CookieSetterStrategy::class);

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
