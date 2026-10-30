<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * A Siren coupon as the coupon routes answer it: the coupon, and each store
 * it's known at.
 */
class CouponPresenter
{
    public function __construct(
        protected CouponIdentityDatastore $identities,
        protected DateFormatterService $dates,
        protected ?ReachableProperties $reachable = null
    ) {
    }

    /**
     * The coupon as {@see present()} shows it, for the member asking: a
     * member limited to some Properties sees only the store copies at those
     * Properties, and nothing of a coupon that works at none of them.
     *
     * @return array<string, mixed>|null Null when the member reaches none of the coupon's stores.
     * @throws DatastoreErrorException
     */
    public function presentReachable(Coupon $coupon): ?array
    {
        $item = $this->present($coupon);
        $reachable = $this->reachable?->getReachablePropertyIds();

        if ($reachable === null) {
            return $item;
        }

        $item['identities'] = array_values(array_filter($item['identities'], fn (array $identity) => in_array($identity['propertyId'], $reachable, true)));

        return $item['identities'] === [] ? null : $item;
    }

    /**
     * The Properties the member reaches, or null for org-wide access.
     *
     * @return list<int>|null
     */
    public function reachablePropertyIds(): ?array
    {
        return $this->reachable?->getReachablePropertyIds();
    }

    /**
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    public function present(Coupon $coupon): array
    {
        $identities = Rows::of($this->identities->andWhere(
            [['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()]],
            null,
            null,
            Fields::ID,
            'ASC'
        ), CouponIdentity::class);

        return [
            'id' => $coupon->getId(),
            'code' => $coupon->getCode(),
            'holderId' => $coupon->getHolderId(),
            'mergedIntoId' => $coupon->getMergedIntoId(),
            'currency' => $coupon->getCurrency(),
            'identities' => array_map(fn (CouponIdentity $identity) => $this->presentIdentity($identity), $identities),
            'dateCreated' => $this->dates->getDateStringOrNull($coupon->getCreatedDate()),
            'dateModified' => $this->dates->getDateStringOrNull($coupon->getModifiedDate()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentIdentity(CouponIdentity $identity): array
    {
        return [
            'id' => $identity->getId(),
            'propertyId' => $identity->getPropertyId(),
            'integration' => $identity->getIntegration(),
            'integrationLabel' => CouponLinkService::labelFor($identity->getIntegration()),
            'code' => $identity->getCode(),
            'bindingCode' => $identity->getBindingCode(),
            'platformId' => $identity->getPlatformId(),
            'deleted' => $identity->isDeleted(),
        ];
    }
}
