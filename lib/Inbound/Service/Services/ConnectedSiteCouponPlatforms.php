<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * Which WordPress platforms a connected site runs, as far as Siren Cloud can
 * tell.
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
        protected CollaboratorAliasesDatastore $aliases
    ) {
    }

    /**
     * The WordPress platforms Cloud has records of on a Property, in the
     * order {@see CouponAliasType::WORDPRESS_PLATFORMS} lists them.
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

        return $known;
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
