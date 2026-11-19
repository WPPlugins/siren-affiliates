<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\SiteCustomerTypes;
use Siren\Extensions\Core\Enums\Features;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\StoreRecords\Core\Interfaces\ReportedIntegrations;

/**
 * Which coupon platforms a connected site runs, as far as Siren Cloud can
 * tell.
 *
 * A site on another platform, such as a Medusa store, has none of the
 * WordPress platforms. It says what it runs in its integrations report, so
 * the integrations it reported with coupon codes count too
 * ({@see self::reportedOn()}).
 *
 * A site does not report its plugins. What Cloud has is what the site sent:
 * its orders and products, kept under the platform's mapping types
 * (`wc_order@property:5`, `edd_order@property:5`), and the coupon codes its
 * panels bound (`coupon@source:wc@property:5`). A platform any of those name
 * is one the site runs.
 *
 * The Coupon codes screen offers those platforms for the site's Property, or
 * every WordPress platform when Cloud knows of none yet, such as a site that
 * has sold nothing. The boot-time move of a site's older coupon codes uses
 * the same answer, and moves them only when it names exactly one platform.
 *
 * Reads through the tenant-scoped datastores, so it only ever sees the
 * current organization's records.
 */
class ConnectedSiteCouponPlatforms
{
    /** The kinds of mapping that show a site runs a platform. */
    protected const MAPPING_KINDS = ['order', 'product'];

    public function __construct(
        protected MappingDatastore $mappings,
        protected CollaboratorAliasesDatastore $aliases,
        protected ?ReportedIntegrations $reported = null
    ) {
    }

    /**
     * The integrations other than the WordPress platforms that the site on a
     * Property reported running with coupon codes, such as `medusa`: each
     * one the site's last report lists, not as a preview, with `coupons`
     * among its features and an id that is an integration key
     * ({@see CouponAliasType::SOURCE_PATTERN}), in the order it reported
     * them, each once. The WordPress platforms are left out, since
     * {@see knownOn()} finds those by their records, so a WordPress site's
     * answer comes from its records alone. Cloud's own inbound sources are left out too
     * ({@see SiteCustomerTypes::isCloudSource()}), since Cloud binds their
     * coupon codes itself. Empty when the site never reported or there is
     * no report reader. A report that can't be read throws, as a failed read
     * of the records does in {@see knownOn()}, so a forwarded sale answers
     * 500 and the site sends it again.
     *
     * @return list<string>
     * @throws DatastoreErrorException When the report can't be read.
     */
    public function reportedOn(int $propertyId): array
    {
        if ($this->reported === null) {
            return [];
        }

        $platforms = [];

        foreach ($this->reported->forProperty($propertyId) ?? [] as $integration) {
            if (
                $integration->preview
                || !in_array(Features::Coupons, $integration->supports, true)
                || array_key_exists($integration->id, CouponAliasType::WORDPRESS_PLATFORMS)
                || preg_match(CouponAliasType::SOURCE_PATTERN, $integration->id) !== 1
                || SiteCustomerTypes::isCloudSource($integration->id)
                || in_array($integration->id, $platforms, true)
            ) {
                continue;
            }

            $platforms[] = $integration->id;
        }

        return $platforms;
    }

    /**
     * The WordPress platforms Cloud has records of on a Property, in the
     * order {@see CouponAliasType::WORDPRESS_PLATFORMS} lists them, then the
     * other integrations the site reported with coupon codes
     * ({@see reportedOn()}).
     *
     * @return string[]
     * @throws DatastoreErrorException
     */
    public function knownOn(int $propertyId): array
    {
        $known = [];

        foreach (array_keys(CouponAliasType::WORDPRESS_PLATFORMS) as $platform) {
            if ($this->hasRecordsOf($platform, $propertyId)) {
                $known[] = $platform;
            }
        }

        return [...$known, ...$this->reportedOn($propertyId)];
    }

    /**
     * The platforms to offer for a site's Property: the ones Cloud knows of,
     * or every WordPress platform when it knows of none.
     *
     * @return string[]
     * @throws DatastoreErrorException
     */
    public function choicesFor(int $propertyId): array
    {
        $known = $this->knownOn($propertyId);

        return $known !== [] ? $known : array_keys(CouponAliasType::WORDPRESS_PLATFORMS);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function hasRecordsOf(string $platform, int $propertyId): bool
    {
        $codes = $this->aliases->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => CouponAliasType::forSource($platform, $propertyId)],
        ], 1);

        if ($codes !== []) {
            return true;
        }

        $types = array_map(
            fn(string $kind): string => ForwardedBinding::qualify($platform . '_' . $kind, $propertyId),
            self::MAPPING_KINDS
        );

        return $this->mappings->andWhere([
            ['column' => 'externalType', 'operator' => 'IN', 'value' => $types],
        ], 1) !== [];
    }
}
