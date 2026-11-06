<?php

namespace Siren\Integrations\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Extensions\Core\Enums\Features;
use Siren\Integrations\Core\Models\IntegrationConnectState;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Recipes\Service\Services\StoreCapabilityService;
use Siren\StoreRecords\Core\Interfaces\ReportedIntegrations;
use Siren\StoreRecords\Core\Models\ReportedIntegration;
use Siren\Webhooks\Service\Services\ConnectedSiteDirectory;

/**
 * The WordPress card in Siren Cloud's Integrations directory.
 *
 * A WordPress site reaches Siren Cloud through the Siren Cloud connector, a
 * plugin the merchant installs and connects. Beacon's catalog lists the
 * WordPress plugins Siren works with, each on its own card, but not
 * WordPress itself, and only Siren Cloud knows whether the org's sites are
 * connected. So Siren Cloud builds this card itself, in the catalog's card
 * shape:
 *
 * - `connectState.connected` is true while any of the org's sites is
 *   connected ({@see ConnectedSiteDirectory}).
 * - `capabilities` are what the connected sites send, read from the
 *   integrations each one last reported: blog post visits from WordPress
 *   itself, form submissions from a form plugin, checkout sales from a store
 *   plugin, renewals and course progress. Each names the plugins that
 *   provide it. With no site connected, or one that never reported, the card
 *   lists everything the connector can send.
 * - `features` are the same, in the recipe browser's words (checkout,
 *   subscription, course, form, {@see StoreCapabilityService}).
 *
 * Its setup is a plugin, so the screen offers the connector's download and
 * install steps, and files the card under "WordPress site".
 */
class WordPressIntegrationCard
{
    public const SLUG = 'wordpress';

    /** The category the card is grouped under. */
    public const CATEGORY = 'website';

    /**
     * What the connector sends, in display order, each with the Siren
     * features that provide it and the plugins that do, for a card no
     * connected site reported on.
     *
     * @var array<string, array{name: string, features: list<string>, plugins: list<string>}>
     */
    private const CAPABILITIES = [
        'blog-post-visits' => [
            'name' => 'Blog post visits',
            'features' => [Features::Posts],
            'plugins' => [],
        ],
        'form-submissions' => [
            'name' => 'Form submissions',
            'features' => [Features::Forms],
            'plugins' => ['Gravity Forms', 'Ninja Forms'],
        ],
        'checkout' => [
            'name' => 'Checkout sales and coupons',
            'features' => [Features::Coupons, Features::ManualOrdering],
            'plugins' => ['WooCommerce', 'Easy Digital Downloads', 'North Commerce', 'LifterLMS'],
        ],
        'renewals' => [
            'name' => 'Subscription renewals',
            'features' => [Features::Renewals],
            'plugins' => ['WooCommerce Subscriptions', 'Easy Digital Downloads', 'North Commerce'],
        ],
        'course-progress' => [
            'name' => 'Course progress',
            'features' => [Features::Courses, Features::Lessons],
            'plugins' => ['LearnDash', 'LifterLMS'],
        ],
    ];

    /** The integration id WordPress itself reports under, which needs no plugin name. */
    private const WORDPRESS_CORE = ReportedIntegration::WORDPRESS_CORE;

    public function __construct(
        protected ConnectedSiteDirectory $sites,
        protected ReportedIntegrations $reported,
        protected TenantContextProvider $tenant,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The card, annotated as the catalog's cards are.
     *
     * @return array<string, mixed>
     */
    public function card(): array
    {
        $propertyIds = $this->connectedPropertyIds();
        $reported = $propertyIds === [] ? null : $this->reportedIntegrations($propertyIds);
        $state = new IntegrationConnectState(self::SLUG, true, $propertyIds !== [], false);
        $capabilities = $this->capabilities($reported);

        return [
            'slug' => self::SLUG,
            'name' => 'WordPress',
            'category' => self::CATEGORY,
            'posture' => 'self-serve',
            'setup' => 'plugin',
            'features' => $this->features($reported),
            'capabilities' => $capabilities,
            'editions' => ['cloud'],
            'tiers' => ['essentials'],
            'capabilityIds' => array_column($capabilities, 'id'),
            'blurb' => 'Connects your WordPress site to Siren Cloud. The Siren Cloud connector sends its sales, form submissions and blog post visits here, so your programs credit the collaborators behind them.',
            'connectedSites' => count($propertyIds),
            'connectState' => $state->toArray(),
            'setupMode' => $state->setupMode('plugin'),
        ];
    }

    /**
     * The Properties of the org's connected sites. A directory that can't be
     * read shows the card as not connected, rather than failing the catalog.
     *
     * @return list<int>
     */
    protected function connectedPropertyIds(): array
    {
        try {
            return array_map(
                static fn(array $site): int => (int) $site['propertyId'],
                $this->sites->list($this->tenant->getOrgId())
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }

    /**
     * What the connected sites last reported, together. Null when none of
     * them ever reported, such as a site on an older connector.
     *
     * @param list<int> $propertyIds
     * @return list<ReportedIntegration>|null
     */
    protected function reportedIntegrations(array $propertyIds): ?array
    {
        $integrations = null;

        foreach ($propertyIds as $propertyId) {
            try {
                $report = $this->reported->forProperty($propertyId);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                $report = null;
            }

            if ($report !== null) {
                $integrations = [...($integrations ?? []), ...array_values(array_filter($report, static fn(ReportedIntegration $integration): bool => !$integration->preview))];
            }
        }

        return $integrations;
    }

    /**
     * @param list<ReportedIntegration>|null $reported
     * @return list<array{id: string, name: string, editions: list<string>, tier: string}>
     */
    protected function capabilities(?array $reported): array
    {
        $capabilities = [];

        foreach (self::CAPABILITIES as $id => $capability) {
            $plugins = $reported === null ? $capability['plugins'] : $this->pluginsWith($reported, $capability['features']);

            if ($plugins === null) {
                continue;
            }

            $capabilities[] = [
                'id' => $id,
                'name' => $plugins === [] ? $capability['name'] : $capability['name'] . ' (' . implode(', ', $plugins) . ')',
                'editions' => ['cloud'],
                'tier' => 'essentials',
            ];
        }

        return $capabilities;
    }

    /**
     * The names of the reported plugins that support any of the features, or
     * null when none does. WordPress itself is left unnamed.
     *
     * @param list<ReportedIntegration> $reported
     * @param list<string> $features
     * @return list<string>|null
     */
    protected function pluginsWith(array $reported, array $features): ?array
    {
        $names = [];
        $found = false;

        foreach ($reported as $integration) {
            if (array_intersect($integration->supports, $features) === []) {
                continue;
            }

            $found = true;

            if ($integration->id !== self::WORDPRESS_CORE) {
                $names[$integration->name] = true;
            }
        }

        return $found ? array_keys($names) : null;
    }

    /**
     * The recipe browser's capabilities the card provides. With no report,
     * every capability the connector can send.
     *
     * @param list<ReportedIntegration>|null $reported
     * @return list<string>
     */
    protected function features(?array $reported): array
    {
        if ($reported === null) {
            return StoreCapabilityService::CAPABILITIES;
        }

        return StoreCapabilityService::capabilitiesForFeatures(array_merge([], ...array_map(
            static fn(ReportedIntegration $integration): array => $integration->supports,
            $reported
        )));
    }
}
