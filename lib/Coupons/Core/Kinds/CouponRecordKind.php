<?php

namespace Siren\Coupons\Core\Kinds;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Events\CouponIdentitySplit;
use Siren\Coupons\Core\Events\CouponsMerged;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\Extensions\Core\Enums\Features;
use Siren\StoreRecords\Core\Abstracts\AbstractStoreRecordKind;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Models\MatchCandidate;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Coupons as a kind of store record: what the shared identity, suggestion
 * and merge services need to know about them.
 *
 * - **Identities** are matched by the code at the store and by the binding
 *   code, such as a Stripe `promo_` id. Either finds the same identity.
 * - **The Siren coupon's code** comes from its first identity, and follows a
 *   rename while the coupon has one identity.
 * - **Store credit coupons** never take a new identity by value, are never
 *   suggested, and can't be merged.
 * - **The match signal** is the same code text, ignoring case, at a
 *   different store.
 * - **A merge** asks which collaborator the survivor credits when the coupons
 *   are linked to different ones. The others are unlinked. The uses move to
 *   the survivor.
 * - **A split** makes a coupon with the identity's code and no collaborator,
 *   and takes the uses that came through the identity.
 */
class CouponRecordKind extends AbstractStoreRecordKind
{
    public const KIND = 'coupon';

    /** The one coupon signal: the same code at another store. */
    public const SIGNAL_SAME_CODE = 'same_code';
    public const STRENGTH_SAME_CODE = 10;

    /** The merge question about the linked collaborator. */
    public const CONFLICT_HOLDER = 'holderId';

    /** The most identities a coupon's suggestions are looked up from. */
    protected const MAX_LOOKUP = 200;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected CouponMergeSuggestionDatastore $suggestions,
        protected CouponUseDatastore $uses
    ) {
    }

    public static function getKind(): string
    {
        return self::KIND;
    }

    public static function getFeature(): string
    {
        return Features::Coupons;
    }

    public function getRecordIdColumn(): string
    {
        return 'couponId';
    }

    public function getRecords(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->coupons;
    }

    public function getIdentities(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->identities;
    }

    public function getSuggestions(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->suggestions;
    }

    /** @inheritDoc */
    public function getMatchColumns(): array
    {
        return CouponIdentity::MATCH_COLUMNS;
    }

    /** @inheritDoc */
    public function identityValues(StoreFact $fact): array
    {
        return array_intersect_key($fact->getValues(), array_flip(CouponIdentity::MATCH_COLUMNS));
    }

    /** @inheritDoc */
    public function recordValues(StoreFact $fact, bool $isNew): array
    {
        $code = $fact->getValue('code');

        if ($code !== null) {
            return ['code' => $code];
        }

        // A coupon Siren knows only by its binding code, such as a Stripe
        // promo id, is named by it until the store sends the typed code.
        return $isNew ? ['code' => (string) $fact->getValue('bindingCode')] : [];
    }

    /** @inheritDoc */
    public function matchClauses(StoreFact $fact): array
    {
        $values = array_values(array_unique(array_values($this->identityValues($fact))));

        if ($values === []) {
            return [];
        }

        return array_map(
            fn (string $column) => ['column' => $column, 'operator' => 'IN', 'value' => $values],
            CouponIdentity::MATCH_COLUMNS
        );
    }

    public function acceptsJoin(StoreRecord $record): bool
    {
        return !($record instanceof Coupon && $record->isStoreCredit());
    }

    /** @inheritDoc */
    public function findMatchCandidates(StoreRecord $record): array
    {
        if (!$record instanceof Coupon || $record->isStoreCredit() || $record->isMerged()) {
            return [];
        }

        $own = $this->liveIdentitiesOf([$record->getId()]);
        $codes = [];
        $stores = [];

        foreach ($own as $identity) {
            $stores[self::storeKey($identity)] = true;

            if ($identity->getCode() !== '') {
                $codes[mb_strtolower($identity->getCode())] = $identity->getCode();
            }
        }

        if ($codes === []) {
            return [];
        }

        $others = Rows::of($this->identities->andWhere([
            ['column' => 'code', 'operator' => 'IN', 'value' => array_values($codes)],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ['column' => 'couponId', 'operator' => '!=', 'value' => $record->getId()],
        ], self::MAX_LOOKUP), CouponIdentity::class);

        $couponIds = [];
        foreach ($others as $other) {
            if (!isset($stores[self::storeKey($other)])) {
                $couponIds[$other->getCouponId()] = true;
            }
        }

        $candidates = [];
        foreach (array_keys($couponIds) as $couponId) {
            $coupon = $this->coupon($couponId);

            if ($coupon !== null && !$coupon->isMerged() && !$coupon->isStoreCredit()) {
                $candidates[] = new MatchCandidate($couponId, self::SIGNAL_SAME_CODE, self::STRENGTH_SAME_CODE);
            }
        }

        return $candidates;
    }

    /** @inheritDoc */
    public function assertMergeable(StoreRecord $survivor, array $merged): void
    {
        foreach ([$survivor, ...$merged] as $coupon) {
            if ($coupon instanceof Coupon && $coupon->isStoreCredit()) {
                throw new MergeRefusedException('Store credit codes can\'t be merged.');
            }
        }
    }

    /** @inheritDoc */
    public function mergeConflicts(StoreRecord $survivor, array $merged): array
    {
        $holders = self::holdersOf([$survivor, ...$merged]);

        return count($holders) > 1 ? [new MergeConflict(self::CONFLICT_HOLDER, $holders)] : [];
    }

    /** @inheritDoc */
    public function moveForMerge(StoreRecord $survivor, array $merged, MergeAnswers $answers): void
    {
        $mergedIds = array_map(fn (StoreRecord $coupon) => $coupon->getId(), $merged);

        foreach (Rows::of($this->uses->andWhere([['column' => 'couponId', 'operator' => 'IN', 'value' => $mergedIds]]), CouponUse::class) as $use) {
            $this->uses->update($use->getId(), ['couponId' => $survivor->getId()]);
        }

        $holders = self::holdersOf([$survivor, ...$merged]);
        $keep = $answers->has(self::CONFLICT_HOLDER) ? (int) $answers->get(self::CONFLICT_HOLDER) : ($holders[0] ?? null);

        if ($survivor instanceof Coupon && $survivor->getHolderId() !== $keep) {
            $this->coupons->update($survivor->getId(), ['holderId' => $keep]);
        }

        foreach ($merged as $coupon) {
            if ($coupon instanceof Coupon && $coupon->getHolderId() !== null) {
                $this->coupons->update($coupon->getId(), ['holderId' => null]);
            }
        }
    }

    /**
     * The uses that came through the pending identity now name the store's
     * own, and a collaborator linked to the pending code, the more recent
     * choice, carries over.
     */
    public function absorbPending(StoreRecord $into, StoreRecord $from, StoreIdentity $pending, StoreIdentity $identity): void
    {
        foreach (Rows::of($this->uses->andWhere([['column' => 'couponIdentityId', 'operator' => '=', 'value' => $pending->getId()]]), CouponUse::class) as $use) {
            $this->uses->update($use->getId(), ['couponId' => $into->getId(), 'couponIdentityId' => $identity->getId()]);
        }

        if ($from instanceof Coupon && $into instanceof Coupon && !$into->isStoreCredit() && $from->getHolderId() !== null && $from->getHolderId() !== $into->getHolderId()) {
            $this->coupons->update($into->getId(), ['holderId' => $from->getHolderId()]);
        }

        if ($from instanceof Coupon && $from->getHolderId() !== null) {
            $this->coupons->update($from->getId(), ['holderId' => null]);
        }
    }

    /** @inheritDoc */
    public function splitRecordValues(StoreIdentity $identity, StoreRecord $from): array
    {
        $code = $identity instanceof CouponIdentity ? ($identity->getCode() !== '' ? $identity->getCode() : $identity->getBindingCode()) : '';

        return [
            'code' => $code !== '' ? $code : ($from instanceof Coupon ? $from->getCode() : ''),
            'holderId' => null,
        ];
    }

    public function moveForSplit(StoreIdentity $identity, StoreRecord $from, StoreRecord $into): void
    {
        foreach (Rows::of($this->uses->andWhere([['column' => 'couponIdentityId', 'operator' => '=', 'value' => $identity->getId()]]), CouponUse::class) as $use) {
            $this->uses->update($use->getId(), ['couponId' => $into->getId()]);
        }
    }

    public function mergedEvent(MergeResult $result): ?Event
    {
        $kept = $result->survivor instanceof Coupon ? $result->survivor->getHolderId() : null;
        $unlinked = array_values(array_filter(
            self::holdersOf([$result->survivorBefore, ...$result->merged]),
            fn (int $holderId) => $holderId !== $kept
        ));

        return new CouponsMerged($result, $unlinked);
    }

    public function splitEvent(SplitResult $result): ?Event
    {
        return new CouponIdentitySplit($result);
    }

    /**
     * The distinct collaborators linked to these coupons, in order.
     *
     * @param list<StoreRecord> $coupons
     * @return list<int>
     */
    protected static function holdersOf(array $coupons): array
    {
        $holders = [];

        foreach ($coupons as $coupon) {
            if ($coupon instanceof Coupon && $coupon->getHolderId() !== null) {
                $holders[$coupon->getHolderId()] = true;
            }
        }

        return array_keys($holders);
    }

    /**
     * @param list<int> $couponIds
     * @return list<CouponIdentity>
     */
    protected function liveIdentitiesOf(array $couponIds): array
    {
        return Rows::of($this->identities->andWhere([
            ['column' => 'couponId', 'operator' => 'IN', 'value' => $couponIds],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ], self::MAX_LOOKUP), CouponIdentity::class);
    }

    protected function coupon(int $couponId): ?Coupon
    {
        try {
            $coupon = $this->coupons->find($couponId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $coupon instanceof Coupon ? $coupon : null;
    }

    protected static function storeKey(CouponIdentity $identity): string
    {
        return $identity->getPropertyId() . "\0" . $identity->getIntegration();
    }
}
