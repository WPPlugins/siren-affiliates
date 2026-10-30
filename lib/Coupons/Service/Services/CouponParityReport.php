<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Support\CouponAliasScope;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Compares the coupon aliases with Siren's coupon records, for the rollout:
 * how many aliases there are in each spelling, how many identities in each
 * scope, and every alias whose coupon is missing or credits someone else.
 * The rollout gate is no mismatches.
 *
 * WordPress shows it on the Tools page and Siren Cloud prints it per org
 * with `siren coupon-parity`.
 */
class CouponParityReport
{
    public const SPELLING_STORE = 'one integration at one Property';
    public const SPELLING_INTEGRATION = 'one integration everywhere';
    public const SPELLING_PROPERTY = 'every integration at one Property';
    public const SPELLING_EVERYWHERE = 'every store';

    public function __construct(
        protected CouponAliasImport $import,
        protected CouponAliasMirror $mirror,
        protected CouponIdentityDatastore $identities
    ) {
    }

    /**
     * @return array{aliases: array<string, int>, identities: array<string, int>, mismatches: list<array{type: string, code: string, holderId: int, couponHolderId: int|null}>}
     * @throws DatastoreErrorException
     */
    public function report(int $limit = 100): array
    {
        $aliases = array_fill_keys(self::scopes(), 0);
        $mismatches = [];

        foreach ($this->import->couponAliases() as $alias) {
            $scope = CouponAliasScope::of($alias->getType());

            if ($scope === null) {
                continue;
            }

            $aliases[self::spelling($scope->propertyId, $scope->integration)]++;

            if (count($mismatches) < $limit && !$this->mirror->mirrors($alias->getType(), $alias->getCode(), $alias->getCollaboratorId())) {
                $mismatches[] = [
                    'type' => $alias->getType(),
                    'code' => $alias->getCode(),
                    'holderId' => $alias->getCollaboratorId(),
                    'couponHolderId' => $this->mirror->couponAt($scope, $alias->getCode())?->getHolderId(),
                ];
            }
        }

        return ['aliases' => $aliases, 'identities' => $this->identitiesByScope(), 'mismatches' => $mismatches];
    }

    /**
     * @return array<string, int>
     * @throws DatastoreErrorException
     */
    protected function identitiesByScope(): array
    {
        $live = ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0];
        $atProperty = ['column' => Fields::PROPERTY_ID, 'operator' => '>', 'value' => Fields::EVERY_PROPERTY];
        $everyProperty = ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => Fields::EVERY_PROPERTY];
        $oneIntegration = ['column' => Fields::INTEGRATION, 'operator' => '!=', 'value' => Fields::EVERY_INTEGRATION];
        $everyIntegration = ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => Fields::EVERY_INTEGRATION];

        return [
            self::SPELLING_STORE => $this->identities->countAndWhere([$live, $atProperty, $oneIntegration]),
            self::SPELLING_INTEGRATION => $this->identities->countAndWhere([$live, $everyProperty, $oneIntegration]),
            self::SPELLING_PROPERTY => $this->identities->countAndWhere([$live, $atProperty, $everyIntegration]),
            self::SPELLING_EVERYWHERE => $this->identities->countAndWhere([$live, $everyProperty, $everyIntegration]),
        ];
    }

    /**
     * @return list<string>
     */
    public static function scopes(): array
    {
        return [self::SPELLING_STORE, self::SPELLING_INTEGRATION, self::SPELLING_PROPERTY, self::SPELLING_EVERYWHERE];
    }

    protected static function spelling(int $propertyId, string $integration): string
    {
        if ($propertyId !== Fields::EVERY_PROPERTY) {
            return $integration !== Fields::EVERY_INTEGRATION ? self::SPELLING_STORE : self::SPELLING_PROPERTY;
        }

        return $integration !== Fields::EVERY_INTEGRATION ? self::SPELLING_INTEGRATION : self::SPELLING_EVERYWHERE;
    }
}
