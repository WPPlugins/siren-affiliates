<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\StoreRecords\Service\Services\RecordCapabilityService;
use Siren\Vendor\PHPNomad\Auth\Interfaces\PlatformContextProvider;
use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\WordPress\Integration\Services\SirenCloudLinks;
use Siren\WordPress\Integration\Services\WordPressReactScripts;

/**
 * Enqueues React admin assets for Siren admin screens.
 *
 * This listener loads the built React frontend assets (from frontend/dist/wordpress)
 * on the appropriate WordPress admin screens.
 *
 * For testing with WP-ENV, this allows visual verification that:
 * - Built JS files load without errors
 * - Entry points mount to their container divs
 * - CSS loads and applies correctly
 * - window.sirenConfig injection works
 *
 * In testing mode, set sirenConfig.apiBase to the dev server URL (http://localhost:5173/siren/v1)
 * so API calls go to MSW mocks.
 *
 * @implements CanHandle<Ready>
 */
class EnqueueReactAdminAssets implements CanHandle
{
    use WithInstanceCache;
    /**
     * Map of WordPress admin hook suffixes to React entry point names.
     *
     * The hook format is: {page}_{hook_suffix}
     * For admin.php pages, the hook suffix is the page slug.
     *
     * @var array<string, array{entry: string, container: string}>
     */
    protected const SCREEN_MAP = [
        // Main Menu — renders support/license for non-lite, programs for lite
        'toplevel_page_siren_main_menu' => [
            'entry' => 'main-menu',
            'container' => 'siren-main-menu',
        ],
        // Programs (submenu under siren_main_menu)
        'siren_page_siren_programs' => [
            'entry' => 'programs',
            'container' => 'siren-programs',
        ],
        // Program Groups (hidden page, Essentials tier)
        'admin_page_siren_program_groups' => [
            'entry' => 'program-groups',
            'container' => 'siren-program-groups',
        ],
        // Collaborators (submenu)
        'siren_page_siren_collaborators' => [
            'entry' => 'collaborators',
            'container' => 'siren-collaborators',
        ],
        // Conversions (submenu)
        'siren_page_siren_conversions' => [
            'entry' => 'conversions',
            'container' => 'siren-conversions',
        ],
        // Events (submenu)
        'siren_page_siren_events' => [
            'entry' => 'events',
            'container' => 'siren-events',
        ],
        // Engagements (hidden submenu — only reached via the conversion detail
        // screen's "Engagement ID" link; not shown in the admin sidebar)
        'admin_page_siren_engagements' => [
            'entry' => 'engagements',
            'container' => 'siren-engagements',
        ],
        // Obligations (submenu)
        'siren_page_siren_obligations' => [
            'entry' => 'obligations',
            'container' => 'siren-obligations',
        ],
        // Fulfillments (submenu)
        'siren_page_siren_fulfillments' => [
            'entry' => 'fulfillments',
            'container' => 'siren-fulfillments',
        ],
        // Transactions (submenu)
        'siren_page_siren_transactions' => [
            'entry' => 'transactions',
            'container' => 'siren-transactions',
        ],
        // Customers, in the menu where customers are provided, and out of
        // it at the same address elsewhere.
        'siren_page_siren_customers' => [
            'entry' => 'customers',
            'container' => 'siren-customers',
        ],
        'admin_page_siren_customers' => [
            'entry' => 'customers',
            'container' => 'siren-customers',
        ],
        // Distributors
        'siren_page_siren_distributors' => [
            'entry' => 'distributors',
            'container' => 'siren-distributors',
        ],
        'siren_page_siren_distributors_edit' => [
            'entry' => 'distributors',
            'container' => 'siren-distributors',
        ],
        // Coupon codes (submenu on a site that keeps its own coupons, or a
        // hidden page when nothing provides coupons)
        'siren_page_siren_coupon_codes' => [
            'entry' => 'coupon-codes',
            'container' => 'siren-coupon-codes',
        ],
        'admin_page_siren_coupon_codes' => [
            'entry' => 'coupon-codes',
            'container' => 'siren-coupon-codes',
        ],
        // Collaborator Groups (hidden page, Plus tier)
        'admin_page_siren_collaborator_groups' => [
            'entry' => 'collaborator-groups',
            'container' => 'siren-collaborator-groups',
        ],
        // Enrollers (submenu, Plus and Pro)
        'siren_page_siren_enrollers' => [
            'entry' => 'enrollers',
            'container' => 'siren-enrollers',
        ],
        // Condition Sets (hidden page, Plus tier): out of the menu, opened
        // from the Enrollers and Notifications lists' "Condition sets" button.
        'admin_page_siren_condition_sets' => [
            'entry' => 'condition-sets',
            'container' => 'siren-condition-sets',
        ],
        // Collaborator workspace — top-level "Siren" parent (slug siren_collaborator,
        // menu title "Siren" → page_type "siren") with Dashboard/Rewards/Performance/
        // Coupons/Profile as siren_page_* submenus. The parent's landing callback
        // renders the Dashboard container, so toplevel_page_siren_collaborator also
        // needs to load the dashboard bundle for users who visit ?page=siren_collaborator
        // directly (e.g. from clicking the sidebar icon before the parent mirror is
        // removed).
        'toplevel_page_siren_collaborator' => [
            'entry' => 'collaborator-dashboard',
            'container' => 'siren-collaborator-dashboard',
            'collaborator' => true,
        ],
        'siren_page_siren_collaborator_dashboard' => [
            'entry' => 'collaborator-dashboard',
            'container' => 'siren-collaborator-dashboard',
            'collaborator' => true,
        ],
        'siren_page_siren_collaborator_rewards' => [
            'entry' => 'collaborator-rewards',
            'container' => 'siren-collaborator-rewards',
            'collaborator' => true,
        ],
        'siren_page_siren_collaborator_performance' => [
            'entry' => 'collaborator-performance',
            'container' => 'siren-collaborator-performance',
            'collaborator' => true,
        ],
        'siren_page_siren_collaborator_coupons' => [
            'entry' => 'collaborator-coupons',
            'container' => 'siren-collaborator-coupons',
            'collaborator' => true,
        ],
        'siren_page_siren_collaborator_profile' => [
            'entry' => 'collaborator-profile',
            'container' => 'siren-collaborator-profile',
            'collaborator' => true,
        ],
    ];

    /**
     * Default base path to the frontend dist directory relative to plugin root.
     * This is used when SIREN_FRONTEND_DIST_PATH is not defined.
     */
    protected const DEFAULT_DIST_PATH = 'frontend/dist/wordpress-lite';

    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasesDatastore;
    protected ConfigDatastore $configDatastore;
    protected PlatformContextProvider $platform;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        CollaboratorAliasesDatastore $aliasesDatastore,
        ConfigDatastore $configDatastore,
        PlatformContextProvider $platform,
        protected ?RecordCapabilityService $recordCapabilities = null
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->aliasesDatastore = $aliasesDatastore;
        $this->configDatastore = $configDatastore;
        $this->platform = $platform;
    }

    /**
     * {@inheritDoc}
     */
    public function handle(Event $event): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('script_loader_tag', [$this, 'addModuleType'], 10, 2);
    }

    /**
     * Add type="module" attribute to our React scripts.
     *
     * ES modules require the type="module" attribute to work properly.
     *
     * @param string $tag The script tag HTML.
     * @param string $handle The script handle.
     * @return string Modified script tag.
     */
    public function addModuleType(string $tag, string $handle): string
    {
        // Only modify our React scripts
        if (strpos($handle, 'siren-react-') === 0) {
            $tag = str_replace(' src=', ' type="module" src=', $tag);
        }

        return $tag;
    }

    /**
     * Enqueue React assets for the current admin screen.
     *
     * @param string $hookSuffix The current admin page hook suffix.
     * @return void
     */
    public function enqueueAssets(string $hookSuffix): void
    {
        $screen = self::SCREEN_MAP[$hookSuffix] ?? null;

        if (!$screen) {
            return;
        }

        $entry = $screen['entry'];
        $distPath = $this->getDistPath();
        $distUrl = $this->getDistUrl();

        // Bail if the build doesn't exist
        if (!file_exists($distPath . '/' . $entry . '.js')) {
            return;
        }

        // 1. Enqueue shared chunks (the app's code and its libraries)
        $this->enqueueSharedChunks($distPath, $distUrl);

        // 2. Enqueue CSS
        $this->enqueueCss($distPath, $distUrl);

        // 3. Enqueue entry point JS
        $entryHandle = 'siren-react-' . $entry;
        wp_enqueue_script(
            $entryHandle,
            $distUrl . '/' . $entry . '.js',
            WordPressReactScripts::HANDLES,
            $this->getVersion($distPath . '/' . $entry . '.js'),
            true // Load in footer
        );

        // 4. Say why the screen is empty if WordPress's React is missing
        wp_enqueue_script(WordPressReactScripts::registerGuard($screen['container']));

        // 5. Inject sirenConfig (with collaborator data for collaborator screens)
        $isCollaboratorScreen = $screen['collaborator'] ?? false;
        $this->injectConfig($entryHandle, $isCollaboratorScreen);
    }

    /**
     * Get the filesystem path to the dist directory.
     *
     * Uses SIREN_FRONTEND_DIST_PATH constant if defined (set by tier-specific plugins),
     * otherwise falls back to the default location.
     *
     * @return string
     */
    protected function getDistPath(): string
    {
        if (defined('SIREN_FRONTEND_DIST_PATH')) {
            return SIREN_FRONTEND_DIST_PATH;
        }

        // Fallback to default path relative to this file
        return dirname(__DIR__, 4) . '/' . self::DEFAULT_DIST_PATH;
    }

    /**
     * Get the URL to the dist directory.
     *
     * @return string
     */
    protected function getDistUrl(): string
    {
        $distPath = $this->getDistPath();

        // Anchor URL generation off the main plugin file so odd wp-content or
        // plugin directory layouts still resolve correctly in wp.org installs.
        $pluginFile = defined('SIREN_PLUGIN_FILE')
            ? SIREN_PLUGIN_FILE
            : dirname(__DIR__, 4) . '/plugin.php';
        $pluginDir = wp_normalize_path(plugin_dir_path($pluginFile));
        $normalizedDistPath = wp_normalize_path($distPath);

        // Most builds live under the plugin directory, so prefer a relative URL
        // from that anchor when possible.
        if (str_starts_with($normalizedDistPath, $pluginDir)) {
            $relativePath = ltrim(str_replace($pluginDir, '', $normalizedDistPath), '/');
            return plugins_url($relativePath, $pluginFile);
        }

        // Fallback to a path relative to the plugin root for tier-specific dist
        // paths that still live inside the broader plugin project.
        $pluginRoot = wp_normalize_path(dirname(__DIR__, 4));
        $relativePath = ltrim(str_replace($pluginRoot . '/', '', $normalizedDistPath), '/');
        return plugins_url($relativePath, $pluginFile);
    }

    /**
     * Enqueue all shared JS chunks from the shared/ directory.
     *
     * Each chunk reads WordPress's React, so each depends on its scripts.
     *
     * @param string $distPath Filesystem path to dist directory.
     * @param string $distUrl URL to dist directory.
     * @return void
     */
    protected function enqueueSharedChunks(string $distPath, string $distUrl): void
    {
        $sharedDir = $distPath . '/shared';

        if (!is_dir($sharedDir)) {
            return;
        }

        $chunks = glob($sharedDir . '/*.js');

        foreach ($chunks as $chunk) {
            $filename = basename($chunk);
            $handle = 'siren-react-shared-' . pathinfo($filename, PATHINFO_FILENAME);

            wp_enqueue_script(
                $handle,
                $distUrl . '/shared/' . $filename,
                WordPressReactScripts::HANDLES,
                $this->getVersion($chunk),
                true
            );
        }
    }

    /**
     * Enqueue all CSS files from the dist directory.
     *
     * @param string $distPath Filesystem path to dist directory.
     * @param string $distUrl URL to dist directory.
     * @return void
     */
    protected function enqueueCss(string $distPath, string $distUrl): void
    {
        $cssFiles = glob($distPath . '/*.css');

        foreach ($cssFiles as $cssFile) {
            $filename = basename($cssFile);
            $handle = 'siren-react-' . pathinfo($filename, PATHINFO_FILENAME);

            wp_enqueue_style(
                $handle,
                $distUrl . '/' . $filename,
                [],
                $this->getVersion($cssFile)
            );
        }
    }

    /**
     * Inject the sirenConfig JavaScript object.
     *
     * @param string $handle The script handle to attach the config to.
     * @param bool $isCollaboratorScreen Whether this is a collaborator dashboard screen
     * @return void
     */
    protected function injectConfig(string $handle, bool $isCollaboratorScreen = false): void
    {
        $cloudLinks = new SirenCloudLinks();
        $config = [
            // Use ?rest_route= format which works regardless of server rewrite configuration.
            // rest_url() returns pretty URLs (/wp-json/...) when permalink_structure is set,
            // but those 404 if the server (e.g. nginx) lacks rewrite rules.
            'apiBase' => home_url('/?rest_route=/siren/v1'),
            'nonce' => wp_create_nonce('wp_rest'),
            'tier' => defined('SIREN_TIER_ACTIVE') ? (string) SIREN_TIER_ACTIVE : 'lite',
            // Client-side access flags that shadow the server-side capability
            // checks. Tabs and buttons that would 403 anyway get hidden here
            // so the UI doesn't offer a path the user can't walk. The server
            // still enforces; this is purely a nicety.
            'capabilities' => [
                'utilities' => current_user_can(
                    'siren_action__read__Siren\\Utilities\\Core\\Models\\UtilitiesAccess'
                ),
                'recipeImport' => current_user_can(
                    'siren_action__create__Siren\\Recipes\\Core\\Models\\RecipeAccess'
                ),
                'recipeExport' => current_user_can(
                    'siren_action__read__Siren\\Recipes\\Core\\Models\\RecipeAccess'
                ),
                // Which kinds of store records, such as coupons, an active
                // extension provides, and whether records of each exist, so
                // a kind's screens show only where they apply.
                'records' => (object) ($this->recordCapabilities?->toArray() ?? []),
            ],
            // Where the Siren Cloud screen links: Siren Cloud's sign-in, which
            // leads to "Get the connector", and its sign-up. Only links: the
            // screen sends nothing to Siren Cloud.
            'sirenCloud' => [
                'signInUrl' => $cloudLinks->signInUrl(),
                'signUpUrl' => $cloudLinks->signUpUrl(),
            ],
        ];

        // For collaborator dashboard screens, inject additional config
        if ($isCollaboratorScreen) {
            $collaborator = $this->getCurrentCollaborator();
            if ($collaborator) {
                $config['collaboratorId'] = $collaborator->getId();
                $config['urlReference'] = (string)$this->configDatastore->getConfigValue(
                    'collaborator',
                    'urlReference',
                    'key',
                    'ref'
                );
                $config['baseUrl'] = $this->platform->getSiteUrl();
                $config['trackingId'] = $this->getTrackingId($collaborator->getId());
            }
        }

        // Allow overriding for development/testing (e.g., to use MSW dev server)
        $config = apply_filters('siren_react_config', $config);

        wp_add_inline_script(
            $handle,
            'window.sirenConfig = ' . wp_json_encode($config) . ';',
            'before'
        );
    }

    /**
     * Get the current user's collaborator record, if any.
     *
     * @return Collaborator|null
     */
    protected function getCurrentCollaborator(): ?Collaborator
    {
        return $this->getFromInstanceCache('collaborator', function () {
            $user = wp_get_current_user();
            if (!$user || !$user->ID) {
                return null;
            }

            try {
                $collaborator = $this->collaboratorDatastore->getCollaboratorFromUserId($user->ID);

                // A buyer a program pays only in points is no collaborator here.
                return $collaborator instanceof Collaborator && $collaborator->isForCollaboratorScreens() ? $collaborator : null;
            } catch (RecordNotFoundException $e) {
                return null;
            } catch (DatastoreErrorException $e) {
                return null;
            }
        });
    }

    /**
     * Get the tracking ID (referral code) for a collaborator.
     *
     * @param int $collaboratorId
     * @return string|null
     */
    protected function getTrackingId(int $collaboratorId): ?string
    {
        try {
            $alias = $this->aliasesDatastore->getAliasForCollaborator($collaboratorId, 'tracking');
            return $alias->getCode();
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            return null;
        }
    }

    /**
     * Get version string for cache busting.
     *
     * @param string $filePath Path to the file.
     * @return string
     */
    protected function getVersion(string $filePath): string
    {
        if (file_exists($filePath)) {
            return (string) filemtime($filePath);
        }

        return '1.0.0';
    }
}
