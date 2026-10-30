<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\StoreRecords\Core\Interfaces\StoreNames;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The `coupons` field on a collaborator: the coupon codes linked to them that
 * a shopper can use, each with the stores it works at and that store's
 * spelling. The collaborator page and the portal read it.
 *
 * A coupon removed from every store, a store credit code, and a store copy
 * with no code a shopper can type are left out.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterCollaboratorCouponsField implements CanHandle
{
    /** The most coupons the field lists for one collaborator. */
    protected const MAX = 200;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected StoreNames $names
    ) {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('coupons', fn (Collaborator $collaborator) => $this->couponsOf($collaborator->getId()));
    }

    /**
     * @return list<array{id: int, code: string, stores: list<array{propertyId: int, storeName: string|null, integration: string, integrationLabel: string, code: string}>}>
     * @throws DatastoreErrorException
     */
    protected function couponsOf(int $collaboratorId): array
    {
        $coupons = Rows::of($this->coupons->andWhere([
            ['column' => 'holderId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
            ['column' => 'currency', 'operator' => 'IS NULL', 'value' => null],
        ], self::MAX, null, 'code', 'ASC'), Coupon::class);

        $listed = [];
        foreach ($coupons as $coupon) {
            $stores = [];

            foreach (Rows::of($this->identities->andWhere([
                ['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()],
                ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ], null, null, Fields::ID, 'ASC'), CouponIdentity::class) as $identity) {
                if ($identity->getCode() === '') {
                    continue;
                }

                $stores[] = [
                    'propertyId' => $identity->getPropertyId(),
                    'storeName' => $this->names->nameOf($identity->getPropertyId()),
                    'integration' => $identity->getIntegration(),
                    'integrationLabel' => CouponLinkService::labelFor($identity->getIntegration()),
                    'code' => $identity->getCode(),
                ];
            }

            if ($stores !== []) {
                $listed[] = ['id' => $coupon->getId(), 'code' => $coupon->getCode(), 'stores' => $stores];
            }
        }

        return $listed;
    }
}
