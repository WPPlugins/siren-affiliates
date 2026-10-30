<?php

namespace Siren\Coupons\Service\Services;

use Siren\Transactions\Core\Services\TestSaleContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Support\CouponAliasScope;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Properties\Core\Events\CouponCodeAssigned;
use Siren\Properties\Core\Events\CouponCodeUnassigned;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Siren\StoreRecords\Service\Services\StoreIdentityService;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;

/**
 * Links a Siren coupon to the collaborator it credits, or unlinks it, and
 * announces the change, whoever asked: the Coupon codes screen, a store's
 * coupon panel, the API, a merge or a recipe.
 *
 * - **Access.** Linking a coupon changes who every one of its stores
 *   credits, so the member must reach every Property among its identities.
 *   An identity for every Property needs org-wide access.
 * - **Store-level requests.** {@see linkAtStore()} names one store's code,
 *   as a panel or an older caller does. It finds or records that store's
 *   identity, and when its coupon also works at stores the member can't
 *   reach, it splits this store's identity off first, so a store-level
 *   request only ever changes that store.
 * - **Activity.** Each store the coupon works at gets `CouponCodeAssigned`
 *   or `CouponCodeUnassigned`, which write the coupon notes.
 * - **Aliases.** Until the switch, the coupon's aliases are written second,
 *   so a downgrade still reads a current holder. The coupon record is the
 *   one matching reads, so an alias the alias rules refuse is logged and
 *   left.
 *
 * Store credit coupons are never linked here. Their codes belong to the
 * store credit features.
 */
class CouponLinkService
{
    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected CollaboratorAliasesDatastore $aliases,
        protected CouponRecordKind $kind,
        protected StoreIdentityService $identityService,
        protected StoreRecordMergeService $merges,
        protected ReachableProperties $reachable,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected CouponUseDatastore $uses,
        protected CouponMergeSuggestionDatastore $suggestions
    ) {
    }

    /**
     * Links the coupon to a collaborator, or unlinks it with null.
     *
     * @throws RecordNotFoundException When the coupon doesn't exist.
     * @throws RecordNotReachableException When the member can't reach every store the coupon works at.
     * @throws MergeRefusedException When the coupon is a store credit code.
     * @throws DatastoreErrorException
     */
    public function link(int $couponId, ?int $holderId): Coupon
    {
        $coupon = $this->liveCoupon($couponId);

        if ($coupon->isStoreCredit()) {
            throw new MergeRefusedException('Siren manages store credit codes. They can\'t be linked to a collaborator.');
        }

        $identities = $this->liveIdentitiesOf($coupon->getId());
        $this->assertReachable($identities);

        $previous = $coupon->getHolderId();

        if ($previous === $holderId) {
            return $coupon;
        }

        $this->coupons->update($coupon->getId(), ['holderId' => $holderId]);

        foreach ($identities as $identity) {
            $this->shadowAlias($identity, $previous, $holderId);
            $this->announce($identity, $previous, $holderId, $coupon->getId());
        }

        return $this->liveCoupon($coupon->getId());
    }

    /**
     * Links the coupon one store names by its code or its own id. It records
     * the store's coupon when Siren doesn't have it, and splits this store
     * off first when the coupon also works at stores the member can't reach.
     *
     * @throws RecordNotReachableException
     * @throws MergeRefusedException
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function linkAtStore(int $propertyId, string $integration, ?string $code, ?string $platformId, ?int $holderId): Coupon
    {
        $fact = new StoreFact($propertyId, strtolower(trim($integration)), $platformId, ['code' => $code], null);

        if ($fact->getPlatformId() === null && $fact->getValue('code') === null) {
            throw new MergeRefusedException('Name the coupon by its code or by the store\'s id for it.');
        }

        $this->assertReachableProperties([$propertyId]);

        /** @var CouponIdentity|null $identity */
        $identity = $this->identityService->find($this->kind, $fact);

        if ($identity === null) {
            if ($fact->getValue('code') === null) {
                throw new RecordNotFoundException('Siren has no coupon with that id at this store.');
            }

            /** @var CouponIdentity|null $identity */
            $identity = $this->identityService->record($this->kind, $fact)->identity;
        }

        if (!$identity instanceof CouponIdentity) {
            throw new RecordNotFoundException('Siren could not record the coupon at this store.');
        }

        $couponId = $identity->getCouponId();

        if (!$this->reachesEvery($this->liveIdentitiesOf($couponId)) && $this->liveIdentitiesOf($couponId) !== [$identity]) {
            $couponId = $this->merges->split($this->kind, $identity->getId())->into->getId();
        }

        return $this->link($couponId, $holderId);
    }

    /**
     * Renames the Siren coupon, the name the screen shows. Each store keeps
     * its own spelling, because matching reads the stores' codes.
     *
     * @throws RecordNotFoundException
     * @throws RecordNotReachableException
     * @throws MergeRefusedException
     * @throws DatastoreErrorException
     */
    public function rename(int $couponId, string $code): Coupon
    {
        $coupon = $this->liveCoupon($couponId);

        if ($coupon->isStoreCredit()) {
            throw new MergeRefusedException('Siren manages store credit codes. They can\'t be renamed here.');
        }

        $this->assertReachable($this->liveIdentitiesOf($coupon->getId()));

        if ($coupon->getCode() !== $code) {
            $this->coupons->update($coupon->getId(), ['code' => $code]);
        }

        return $this->liveCoupon($coupon->getId());
    }

    /**
     * Removes a coupon no store reported and no shopper used, such as a code
     * added by hand that was never sent. A store's coupon stays, because the
     * store owns it, and a used one stays for its history.
     *
     * @throws RecordNotFoundException
     * @throws RecordNotReachableException
     * @throws MergeRefusedException
     * @throws DatastoreErrorException
     */
    public function remove(int $couponId): void
    {
        $coupon = $this->liveCoupon($couponId);

        if ($coupon->getId() !== $couponId) {
            throw new RecordNotFoundException('That coupon doesn\'t exist.');
        }

        if ($coupon->isStoreCredit()) {
            throw new MergeRefusedException('Siren manages store credit codes. They can\'t be removed here.');
        }

        $identities = Rows::of($this->identities->andWhere([['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()]]), CouponIdentity::class);
        $this->assertReachable($identities);

        foreach ($identities as $identity) {
            if ($identity->getPlatformId() !== null) {
                throw new MergeRefusedException('A store sent this coupon, so it stays in Siren. Remove it at the store instead.');
            }
        }

        if ($this->uses->countAndWhere([['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()]]) > 0) {
            throw new MergeRefusedException('Shoppers have used this coupon, so it stays in Siren for its history.');
        }

        if ($coupon->getHolderId() !== null) {
            $this->link($coupon->getId(), null);
        }

        /** @phpstan-ignore argument.type */
        $this->suggestions->deleteWhere([['column' => 'recordId', 'operator' => '=', 'value' => $coupon->getId()]]);
        /** @phpstan-ignore argument.type */
        $this->suggestions->deleteWhere([['column' => 'otherRecordId', 'operator' => '=', 'value' => $coupon->getId()]]);
        /** @phpstan-ignore argument.type */
        $this->identities->deleteWhere([['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()]]);
        $this->coupons->delete($coupon->getId());
    }

    /**
     * Unlinks every coupon a deleted collaborator held, so the records stay
     * and show as unlinked.
     *
     * @throws DatastoreErrorException
     */
    public function releaseHolder(int $collaboratorId): int
    {
        $released = 0;

        foreach (Rows::of($this->coupons->andWhere([['column' => 'holderId', 'operator' => '=', 'value' => $collaboratorId]]), Coupon::class) as $coupon) {
            if ($coupon->isStoreCredit()) {
                continue;
            }

            $this->coupons->update($coupon->getId(), ['holderId' => null]);

            foreach ($this->liveIdentitiesOf($coupon->getId()) as $identity) {
                $this->announce($identity, $collaboratorId, null, $coupon->getId());
            }

            $released++;
        }

        return $released;
    }

    /**
     * The alias type that spells an identity's scope.
     */
    public static function aliasTypeOf(CouponIdentity $identity): string
    {
        $propertyId = $identity->getPropertyId() === Fields::EVERY_PROPERTY ? null : $identity->getPropertyId();

        if ($identity->getIntegration() === Fields::EVERY_INTEGRATION) {
            return ForwardedBinding::qualify(CouponAliasType::TYPE, $propertyId);
        }

        return CouponAliasType::forSource($identity->getIntegration(), $propertyId);
    }

    /**
     * A store's name for an integration, for the activity notes.
     */
    public static function labelFor(string $integration): string
    {
        if ($integration === Fields::EVERY_INTEGRATION) {
            return 'every integration';
        }

        // A store's test mode, such as `stripe_test`, reads "Stripe test mode".
        if (TestSaleContext::isTestIntegration($integration)) {
            return self::labelFor(TestSaleContext::liveIntegration($integration)) . ' test mode';
        }

        return CouponAliasType::WORDPRESS_PLATFORMS[$integration] ?? ucfirst($integration);
    }

    /**
     * Writes the coupon's link to its alias at one identity's scope.
     */
    protected function shadowAlias(CouponIdentity $identity, ?int $previous, ?int $holderId): void
    {
        $code = $identity->getCode() !== '' ? $identity->getCode() : $identity->getBindingCode();
        $type = self::aliasTypeOf($identity);

        if ($code === '' || CouponAliasScope::of($type) === null) {
            return;
        }

        try {
            if ($previous !== null) {
                /** @phpstan-ignore argument.type */
                $this->aliases->deleteWhere([
                    ['column' => 'code', 'operator' => '=', 'value' => $code],
                    ['column' => 'type', 'operator' => '=', 'value' => $type],
                ]);
            }

            if ($holderId !== null) {
                $this->aliases->create(['code' => $code, 'type' => $type, 'collaboratorId' => $holderId]);
            }
        } catch (DuplicateEntryException $e) {
            $this->logger->warning('A coupon was linked, but its older alias could not follow, because the alias rules hold the code elsewhere.', [
                'code' => $code,
                'type' => $type,
            ]);
        }
    }

    protected function announce(CouponIdentity $identity, ?int $previous, ?int $holderId, int $couponId): void
    {
        $code = $identity->getCode() !== '' ? $identity->getCode() : $identity->getBindingCode();
        $propertyId = $identity->getPropertyId() === Fields::EVERY_PROPERTY ? null : $identity->getPropertyId();
        $label = self::labelFor($identity->getIntegration());

        if ($previous !== null) {
            $this->events->broadcast(new CouponCodeUnassigned($code, $identity->getIntegration(), $previous, $propertyId, $label, $couponId));
        }

        if ($holderId !== null) {
            $this->events->broadcast(new CouponCodeAssigned($code, $identity->getIntegration(), $holderId, $propertyId, $label, $couponId));
        }
    }

    /**
     * @param list<CouponIdentity> $identities
     * @throws RecordNotReachableException
     */
    protected function assertReachable(array $identities): void
    {
        $this->assertReachableProperties(array_map(fn (CouponIdentity $identity) => $identity->getPropertyId(), $identities));
    }

    /**
     * @param list<int> $propertyIds
     * @throws RecordNotReachableException
     */
    protected function assertReachableProperties(array $propertyIds): void
    {
        if (!$this->reachesProperties($propertyIds)) {
            throw new RecordNotReachableException('You can\'t change who this coupon credits, because it works at stores you can\'t reach.');
        }
    }

    /**
     * @param list<CouponIdentity> $identities
     */
    protected function reachesEvery(array $identities): bool
    {
        return $this->reachesProperties(array_map(fn (CouponIdentity $identity) => $identity->getPropertyId(), $identities));
    }

    /**
     * @param list<int> $propertyIds
     */
    protected function reachesProperties(array $propertyIds): bool
    {
        $reachable = $this->reachable->getReachablePropertyIds();

        if ($reachable === null) {
            return true;
        }

        foreach ($propertyIds as $propertyId) {
            if ($propertyId === Fields::EVERY_PROPERTY || !in_array($propertyId, $reachable, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<CouponIdentity>
     * @throws DatastoreErrorException
     */
    protected function liveIdentitiesOf(int $couponId): array
    {
        return Rows::of($this->identities->andWhere([
            ['column' => 'couponId', 'operator' => '=', 'value' => $couponId],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ], null, null, Fields::ID, 'ASC'), CouponIdentity::class);
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function liveCoupon(int $couponId): Coupon
    {
        for ($hop = 0; $hop < 10; $hop++) {
            $coupon = $this->coupons->find($couponId);

            if (!$coupon instanceof Coupon) {
                break;
            }

            if ($coupon->getMergedIntoId() === null) {
                return $coupon;
            }

            $couponId = $coupon->getMergedIntoId();
        }

        throw new RecordNotFoundException('That coupon doesn\'t exist.');
    }
}
