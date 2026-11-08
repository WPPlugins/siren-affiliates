<?php

namespace Siren\Coupons\Service\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The Coupon codes screen's list: Siren coupons, one row each, with the
 * stores each works at, the collaborator it credits, its uses and its open
 * merge suggestions. Listing, searching, filtering and paging are ordinary
 * queries over Siren's own rows.
 *
 * A member limited to some Properties sees only the coupons that work at a
 * store they can reach, and only those stores.
 */
class CouponListService
{
    /** The most store copies a filter reads to find the coupons it keeps. */
    protected const MAX_FILTER_ROWS = 10000;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected CouponUseDatastore $uses,
        protected CouponMergeSuggestionDatastore $suggestions,
        protected CollaboratorDatastore $collaborators,
        protected ReachableProperties $reachable,
        protected CouponPresenter $presenter
    ) {
    }

    /**
     * @param array{propertyId?: int|null, integration?: string|null, search?: string|null, linked?: bool|null, holderId?: int|null, kind?: string|null, includeRemoved?: bool, suggested?: bool, transactionId?: int|null} $filters
     * @param int<1, max> $page
     * @param int<1, 100> $perPage
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int}
     * @throws DatastoreErrorException
     */
    public function list(array $filters, int $page = 1, int $perPage = 25): array
    {
        $clauses = [['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null]];
        $clauses[] = ($filters['kind'] ?? 'attribution') === 'credit'
            ? ['column' => 'currency', 'operator' => 'IS NOT NULL', 'value' => null]
            : ['column' => 'currency', 'operator' => 'IS NULL', 'value' => null];

        if (($filters['linked'] ?? null) !== null) {
            $clauses[] = ['column' => 'holderId', 'operator' => $filters['linked'] ? 'IS NOT NULL' : 'IS NULL', 'value' => null];
        }

        if (($filters['holderId'] ?? null) !== null) {
            $clauses[] = ['column' => 'holderId', 'operator' => '=', 'value' => $filters['holderId']];
        }

        $only = null;

        $reachable = $this->reachable->getReachablePropertyIds();
        if ($reachable !== null) {
            $only = $this->couponIdsWhere([['column' => Fields::PROPERTY_ID, 'operator' => 'IN', 'value' => $reachable === [] ? [-1] : $reachable]]);
        }

        if (($filters['propertyId'] ?? null) !== null || (($filters['integration'] ?? '') !== '')) {
            $store = [];
            if (($filters['propertyId'] ?? null) !== null) {
                $store[] = ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $filters['propertyId']];
            }
            if (($filters['integration'] ?? '') !== '') {
                $store[] = ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $filters['integration']];
            }
            if (!($filters['includeRemoved'] ?? false)) {
                $store[] = ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0];
            }
            $only = self::intersect($only, $this->couponIdsWhere($store));
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $only = self::intersect($only, $this->searchIds($search));
        }

        if ($filters['suggested'] ?? false) {
            $only = self::intersect($only, $this->suggestedIds());
        }

        if (($filters['transactionId'] ?? null) !== null) {
            $used = Rows::of($this->uses->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $filters['transactionId']]], self::MAX_FILTER_ROWS), CouponUse::class);
            $only = self::intersect($only, array_values(array_unique(array_map(fn (CouponUse $use): int => $use->getCouponId(), $used))));
        }

        if ($only !== null) {
            $clauses[] = ['column' => 'id', 'operator' => 'IN', 'value' => $only === [] ? [-1] : $only];
        }

        if (!($filters['includeRemoved'] ?? false)) {
            $removed = $this->removedEverywhereIds();
            if ($removed !== []) {
                $clauses[] = ['column' => 'id', 'operator' => 'NOT IN', 'value' => $removed];
            }
        }

        $total = $this->coupons->countAndWhere($clauses);
        $rows = Rows::of($this->coupons->andWhere($clauses, $perPage, $page > 1 ? ($page - 1) * $perPage : null, 'code', 'ASC'), Coupon::class);

        return [
            'items' => array_map(fn (Coupon $coupon) => $this->row($coupon, $reachable), $rows),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
        ];
    }

    /**
     * One coupon as the screen shows it: the coupon, its stores (only the
     * reachable ones for a limited member), its collaborator, its uses and
     * its open suggestions.
     *
     * @param list<int>|null $reachable
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    public function row(Coupon $coupon, ?array $reachable = null): array
    {
        $item = $this->presenter->present($coupon);

        if ($reachable !== null) {
            $item['identities'] = array_values(array_filter($item['identities'], fn (array $identity) => in_array($identity['propertyId'], $reachable, true)));
        }

        $item['holder'] = $this->holder($coupon->getHolderId());
        $item['uses'] = $this->usesOf($coupon->getId());
        $item['suggestions'] = $this->openSuggestionsOf($coupon->getId());

        return $item;
    }

    /**
     * @return array{id: int, name: string, status: string}|null
     * @throws DatastoreErrorException
     */
    protected function holder(?int $holderId): ?array
    {
        if ($holderId === null) {
            return null;
        }

        try {
            $collaborator = $this->collaborators->find($holderId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        if (!$collaborator instanceof Collaborator) {
            return null;
        }

        return ['id' => $collaborator->getId(), 'name' => CollaboratorDisplayName::forMerchant($collaborator), 'status' => (string) $collaborator->getStatus()];
    }

    /**
     * @return array{count: int, lastUsedAt: string|null}
     * @throws DatastoreErrorException
     */
    protected function usesOf(int $couponId): array
    {
        $count = $this->uses->countAndWhere([['column' => 'couponId', 'operator' => '=', 'value' => $couponId]]);
        $last = $count === 0 ? [] : Rows::of($this->uses->andWhere([['column' => 'couponId', 'operator' => '=', 'value' => $couponId]], 1, null, 'dateCreated', 'DESC'), CouponUse::class);

        return ['count' => $count, 'lastUsedAt' => isset($last[0]) ? $last[0]->getCreatedDate()->format(DATE_ATOM) : null];
    }

    /**
     * @return list<array{id: int, couponId: int, code: string, signal: string, strength: int, stores: list<array{propertyId: mixed, integration: mixed, integrationLabel: mixed}>}>
     * @throws DatastoreErrorException
     */
    protected function openSuggestionsOf(int $couponId): array
    {
        $rows = Rows::of($this->suggestions->where([
            ['type' => 'OR', 'clauses' => [
                ['column' => 'recordId', 'operator' => '=', 'value' => $couponId],
                ['column' => 'otherRecordId', 'operator' => '=', 'value' => $couponId],
            ]],
            ['type' => 'AND', 'clauses' => [['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]]],
        ], 5, null, 'strength', 'DESC'), MergeSuggestion::class);

        $items = [];
        foreach ($rows as $row) {
            $otherId = $row->getRecordId() === $couponId ? $row->getOtherRecordId() : $row->getRecordId();

            try {
                $other = $this->coupons->find($otherId);
            } catch (RecordNotFoundException $e) {
                continue;
            }

            if ($other instanceof Coupon && !$other->isMerged()) {
                $stores = array_map(
                    fn (array $identity) => ['propertyId' => $identity['propertyId'], 'integration' => $identity['integration'], 'integrationLabel' => $identity['integrationLabel']],
                    array_values(array_filter($this->presenter->present($other)['identities'], fn (array $identity) => !$identity['deleted']))
                );
                $items[] = ['id' => $row->getId(), 'couponId' => $other->getId(), 'code' => $other->getCode(), 'signal' => $row->getSignal(), 'strength' => $row->getStrength(), 'stores' => $stores];
            }
        }

        return $items;
    }

    /**
     * Coupons whose code, store copy or collaborator matches the search.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function searchIds(string $search): array
    {
        $like = '%' . $search . '%';
        $ids = [];

        foreach (Rows::of($this->coupons->andWhere([['column' => 'code', 'operator' => 'LIKE', 'value' => $like]], self::MAX_FILTER_ROWS), Coupon::class) as $coupon) {
            $ids[$coupon->getId()] = true;
        }

        foreach (['code', 'bindingCode', Fields::PLATFORM_ID] as $column) {
            foreach ($this->couponIdsWhere([['column' => $column, 'operator' => 'LIKE', 'value' => $like]]) as $id) {
                $ids[$id] = true;
            }
        }

        $holders = [];
        foreach (Rows::of($this->collaborators->andWhere([['column' => 'fullName', 'operator' => 'LIKE', 'value' => $like]], 200), Collaborator::class) as $collaborator) {
            $holders[] = $collaborator->getId();
        }

        if ($holders !== []) {
            foreach (Rows::of($this->coupons->andWhere([['column' => 'holderId', 'operator' => 'IN', 'value' => $holders]], self::MAX_FILTER_ROWS), Coupon::class) as $coupon) {
                $ids[$coupon->getId()] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Coupons with an open merge suggestion.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function suggestedIds(): array
    {
        $ids = [];

        foreach (Rows::of($this->suggestions->andWhere([['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]], self::MAX_FILTER_ROWS), MergeSuggestion::class) as $row) {
            $ids[$row->getRecordId()] = true;
            $ids[$row->getOtherRecordId()] = true;
        }

        return array_keys($ids);
    }

    /**
     * Coupons every store removed: they have store copies, and none is live.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function removedEverywhereIds(): array
    {
        $deleted = $this->couponIdsWhere([['column' => Fields::DELETED, 'operator' => '=', 'value' => 1]]);

        if ($deleted === []) {
            return [];
        }

        $live = $this->couponIdsWhere([
            ['column' => 'couponId', 'operator' => 'IN', 'value' => $deleted],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ]);

        return array_values(array_diff($deleted, $live));
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function couponIdsWhere(array $clauses): array
    {
        $ids = [];

        foreach (Rows::of($this->identities->andWhere($clauses, self::MAX_FILTER_ROWS), CouponIdentity::class) as $identity) {
            $ids[$identity->getCouponId()] = true;
        }

        return array_keys($ids);
    }

    /**
     * @param list<int>|null $current
     * @param list<int> $more
     * @return list<int>
     */
    protected static function intersect(?array $current, array $more): array
    {
        return $current === null ? $more : array_values(array_intersect($current, $more));
    }
}
