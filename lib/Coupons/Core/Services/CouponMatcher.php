<?php

namespace Siren\Coupons\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Models\CouponMatch;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Matches a code a store handed over to a Siren coupon, once, at the edge.
 *
 * It looks among live identities, comparing the code to each identity's
 * code and then its binding code, without regard to case, in a fixed order
 * core defines once:
 *
 * 1. this Property and this integration;
 * 2. this Property and every integration;
 * 3. every Property and this integration;
 * 4. every Property and every integration.
 *
 * Steps 2 to 4 only find wide identities carried over from older data. When
 * the store didn't say which integration the code came from, each step takes
 * any integration at that Property, oldest identity first, so core never
 * keeps a list of platforms. With no Property at all, such as an event sent
 * with an API key, it looks at every Property, as the alias lookup did. It
 * follows a merged coupon to the one it was merged into, and never matches a
 * store credit coupon.
 *
 * A Property-wide code, one for every integration at one Property, is a
 * connected site's code from before codes named their platform. So it
 * credits the site's own integrations, never an inbound source connected to
 * the same Property, and a use that names no integration looks only at the
 * site's own codes. The caller says which integrations are inbound sources,
 * from the sources Siren has registered.
 */
class CouponMatcher
{
    /** How many merges a coupon link is followed through. */
    protected const MERGE_HOPS = 10;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities
    ) {
    }

    /**
     * The coupon and identity a code names at a store, or null.
     *
     * @param string|null $integration The integration the code came from, or null when the store didn't say.
     * @param int|null $propertyId The store's Property, 0 on a standalone install, or null when no store is known.
     * @param list<string> $inboundIntegrations The integrations that are inbound sources rather than a site's own.
     * @throws DatastoreErrorException
     */
    public function match(string $code, ?string $integration, ?int $propertyId, array $inboundIntegrations = []): ?CouponMatch
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $integration = $integration === null || trim($integration) === '' ? null : strtolower(trim($integration));

        $inbound = $integration !== null && in_array($integration, $inboundIntegrations, true);

        foreach ($this->steps($integration, $propertyId) as [$stepProperty, $stepIntegration]) {
            $propertyWide = $stepProperty !== null && $stepProperty !== Fields::EVERY_PROPERTY && $stepIntegration === Fields::EVERY_INTEGRATION;

            if ($propertyWide && $inbound) {
                // A site's older code never credits an inbound source on the same Property.
                continue;
            }

            foreach (['code', 'bindingCode'] as $column) {
                foreach ($this->identitiesAt($column, $code, $stepProperty, $stepIntegration) as $identity) {
                    if ($stepIntegration === null && $stepProperty !== null && in_array($identity->getIntegration(), $inboundIntegrations, true)) {
                        // A use that names no integration came from the site, not an inbound source.
                        continue;
                    }

                    $coupon = $this->live($identity->getCouponId());

                    if ($coupon !== null && !$coupon->isStoreCredit()) {
                        return new CouponMatch($coupon, $identity);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Whether a code at a store is one of Siren's store credit codes, which
     * the match leaves out and nothing records as an affiliate code.
     *
     * @throws DatastoreErrorException
     */
    public function isStoreCreditCode(string $code, ?string $integration, ?int $propertyId): bool
    {
        $code = trim($code);

        if ($code === '') {
            return false;
        }

        $integration = $integration === null || trim($integration) === '' ? null : strtolower(trim($integration));

        foreach ($this->steps($integration, $propertyId) as [$stepProperty, $stepIntegration]) {
            foreach ($this->identitiesAt('code', $code, $stepProperty, $stepIntegration) as $identity) {
                if ($this->live($identity->getCouponId())?->isStoreCredit() === true) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The collaborator a code credits at a store, or null.
     *
     * @throws DatastoreErrorException
     */
    /**
     * @param list<string> $inboundIntegrations
     * @throws DatastoreErrorException
     */
    public function holderOf(string $code, ?string $integration, ?int $propertyId, array $inboundIntegrations = []): ?int
    {
        return $this->match($code, $integration, $propertyId, $inboundIntegrations)?->coupon->getHolderId();
    }

    /**
     * The scopes to look in, in order. A null Property or integration means any.
     *
     * @return list<array{0: int|null, 1: string|null}>
     */
    protected function steps(?string $integration, ?int $propertyId): array
    {
        if ($propertyId === null) {
            // No store is known: any Property, this integration first, then
            // the codes kept for every integration.
            return $integration === null
                ? [[null, null]]
                : [[null, $integration], [null, Fields::EVERY_INTEGRATION]];
        }

        $steps = [
            [$propertyId, $integration],
            [$propertyId, Fields::EVERY_INTEGRATION],
            [Fields::EVERY_PROPERTY, $integration],
            [Fields::EVERY_PROPERTY, Fields::EVERY_INTEGRATION],
        ];

        $unique = [];
        foreach ($steps as $step) {
            $unique[$step[0] . "\0" . ($step[1] ?? "\1")] = $step;
        }

        return array_values($unique);
    }

    /**
     * @return list<CouponIdentity>
     * @throws DatastoreErrorException
     */
    protected function identitiesAt(string $column, string $code, ?int $propertyId, ?string $integration): array
    {
        $clauses = [
            ['column' => $column, 'operator' => '=', 'value' => $code],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ];

        if ($propertyId !== null) {
            $clauses[] = ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $propertyId];
        }

        if ($integration !== null) {
            $clauses[] = ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $integration];
        }

        return Rows::of($this->identities->andWhere($clauses, 20, null, Fields::ID, 'ASC'), CouponIdentity::class);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function live(int $couponId): ?Coupon
    {
        for ($hop = 0; $hop < static::MERGE_HOPS; $hop++) {
            try {
                $coupon = $this->coupons->find($couponId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$coupon instanceof Coupon) {
                return null;
            }

            if ($coupon->getMergedIntoId() === null) {
                return $coupon;
            }

            $couponId = $coupon->getMergedIntoId();
        }

        return null;
    }
}
