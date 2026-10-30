<?php

namespace Siren\Recipes\Service\Services;

use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Service\Builders\ExtensionQueryBuilder;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

/**
 * Reports what the current store can do, in the vocabulary the recipe browser
 * filters on. Powers the "Works with my setup" facet: the browser needs to know
 * which integrations are active and which capabilities they provide so it can
 * show whether a recipe fits without the merchant installing anything else.
 *
 * Recipes describe what they need with four capabilities — checkout,
 * subscription, course, form. We derive those from the live Siren feature flags
 * the active extensions advertise via {@see \Siren\Extensions\Core\Interfaces\Extension::getSupports()},
 * which is more accurate than mapping by plugin name: a commerce-capable LMS,
 * for example, reports both course and checkout support.
 *
 * @see \Siren\Extensions\Service\Services\ExtensionRegistryService
 */
class StoreCapabilityService
{
    /** Recipe-browser capabilities, in display order. */
    public const CAPABILITIES = ['checkout', 'subscription', 'course', 'form'];

    /**
     * Siren feature flag → recipe-browser capabilities. A feature grants the
     * store every capability it maps to. Forms grants both form *and* checkout:
     * form plugins (Gravity Forms, Ninja Forms) can take payments, so a forms
     * integration can drive a checkout/sale as well as a lead. Lessons/Posts
     * intentionally map to nothing in this vocabulary.
     *
     * @var array<string, string[]>
     */
    private const FEATURE_CAPABILITY_MAP = [
        Features::Coupons        => ['checkout'],
        Features::ManualOrdering => ['checkout'],
        Features::Renewals       => ['subscription'],
        Features::Courses        => ['course'],
        Features::Forms          => ['form', 'checkout'],
    ];

    public function __construct(
        protected ExtensionRegistryService $extensions
    ) {
    }

    /**
     * The active integrations, as lightweight records for the browser's
     * Integrations facet and the "Works with my setup" label.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function getActiveIntegrations(): array
    {
        $active = $this->extensions->query((new ExtensionQueryBuilder())->isActive());

        $records = [];
        foreach ($active as $extension) {
            $records[] = [
                'id' => $extension->getId(),
                'name' => $extension->getName(),
            ];
        }

        return $records;
    }

    /**
     * The capabilities the active extensions provide, deduplicated and ordered.
     *
     * @return string[] Subset of {@see self::CAPABILITIES}.
     */
    public function getCapabilities(): array
    {
        $features = [];
        foreach ($this->extensions->query((new ExtensionQueryBuilder())->isActive()) as $extension) {
            array_push($features, ...$extension->getSupports());
        }

        return self::capabilitiesForFeatures($features);
    }

    /**
     * The capabilities a set of Siren features provides, deduplicated and in
     * {@see self::CAPABILITIES} order. Siren Cloud's WordPress card reads a
     * connected site's reported features through this.
     *
     * @param string[] $features Feature values, such as `coupons`.
     * @return list<string> Subset of {@see self::CAPABILITIES}.
     */
    public static function capabilitiesForFeatures(array $features): array
    {
        $capabilities = [];
        foreach ($features as $feature) {
            foreach (self::FEATURE_CAPABILITY_MAP[$feature] ?? [] as $capability) {
                $capabilities[$capability] = true;
            }
        }

        // Preserve the canonical capability order for stable output.
        return array_values(array_filter(
            self::CAPABILITIES,
            static fn(string $capability): bool => isset($capabilities[$capability])
        ));
    }
}
