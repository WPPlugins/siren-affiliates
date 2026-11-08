<?php

namespace Siren\Opportunities\Service\Services;

use DateTimeInterface;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Interfaces\PrunedEngagementArchive;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningService as OpportunityPruningServiceInterface;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityPruningService implements OpportunityPruningServiceInterface
{
    public const SAFETY_MARGIN_SECONDS = 86400;

    /**
     * Mapping types that only record where a row came from. They identify
     * no one, so they go with the opportunity:
     *
     * - `wpmig:` maps a store's row to the one its migration landed.
     * - `wpmig-stand-in:` marks a stand-in for a row the store removed.
     * - `wpmig-replaced:` remembers a row a later run put in place of another.
     * - `created@` names the store that opened the opportunity.
     *
     * Every other type counts as a binding, including the other migration
     * types. `wpmig-matched:` says a store's record was merged into one Cloud
     * already had, and `wpmig-issued-code` holds a collaborator's code. Neither
     * is written for an opportunity today, and one that was would tie it to
     * another record, so it is kept.
     */
    public const BOOKKEEPING_TYPE_PREFIXES = ['wpmig:', 'wpmig-stand-in:', 'wpmig-replaced:', 'created@'];

    public function __construct(
        protected OpportunityDatastore $opportunities,
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected MappingDatastore $mappings,
        protected CustomerOpportunityDatastore $customerOpportunities,
        protected EngagementExpiryService $expiry,
        protected PrunedEngagementArchive $archive
    ) {
    }

    public function isPrunable(int $opportunityId, DateTimeInterface $now): bool
    {
        return $this->expiredEngagements($opportunityId, $now) !== null;
    }

    public function prune(int $opportunityId, DateTimeInterface $now): bool
    {
        $expired = $this->expiredEngagements($opportunityId, $now);
        if ($expired === null) {
            return false;
        }

        // First, and outside the loop: if this throws, nothing is deleted.
        if ($expired !== []) {
            $this->archive->archive($expired);
        }

        foreach ($expired as $engagementId) {
            $this->engagements->delete($engagementId);
        }

        $this->mappings->deleteMappingsForLocalId($opportunityId, Opportunity::MAPPING_LOCAL_TYPE);
        $this->opportunities->delete($opportunityId);

        return true;
    }

    /**
     * The ids among $opportunityIds that may be pruned now, read with one
     * query per kind of record for the whole list. An id with no opportunity
     * is not prunable.
     *
     * @param int[] $opportunityIds
     * @return int[]
     */
    public function prunableAmong(array $opportunityIds, DateTimeInterface $now): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $opportunityIds), fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        /** @var Opportunity[] $opportunities */
        $opportunities = $this->opportunities->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]);

        $bound = [];
        /** @var Mapping[] $mappings */
        $mappings = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'localId', 'operator' => 'IN', 'value' => $ids],
        ]);
        foreach ($mappings as $mapping) {
            if (!self::isBookkeeping($mapping->getExternalType())) {
                $bound[$mapping->getLocalId()] = true;
            }
        }

        foreach ($this->customerLinks($ids) as $link) {
            $bound[$link->getOpportunityId()] = true;
        }

        $engagementsOf = [];
        /** @var Engagement[] $engagements */
        $engagements = $this->engagements->andWhere([['column' => 'opportunityId', 'operator' => 'IN', 'value' => $ids]]);
        foreach ($engagements as $engagement) {
            $engagementsOf[$engagement->getOpportunityId()][] = $engagement;
        }

        $converted = [];
        if ($engagements !== []) {
            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'engagementId', 'operator' => 'IN', 'value' => array_map(fn (Engagement $engagement) => $engagement->getId(), $engagements)],
            ]);
            foreach ($conversions as $conversion) {
                $converted[$conversion->getEngagementId()] = true;
            }
        }

        // Each program's expiry settings are read once for the whole list.
        $windows = [];
        $isExpired = function (Engagement $engagement) use (&$windows, $now): bool {
            $programId = $engagement->getProgramId();
            $windows[$programId] ??= [$this->expiry->getExpirationSeconds($programId), $this->expiry->getGraceUntil($programId)];

            return EngagementExpiryService::isExpiredUnder($windows[$programId][0], $windows[$programId][1], $engagement, $now);
        };

        $prunable = [];
        foreach ($opportunities as $opportunity) {
            $id = $opportunity->getId();
            $expired = $this->expiredUnderRule(
                $opportunity,
                $now,
                fn () => isset($bound[$id]),
                fn () => $engagementsOf[$id] ?? [],
                fn (Engagement $engagement) => isset($converted[$engagement->getId()]),
                $isExpired
            );

            if ($expired !== null) {
                $prunable[] = $id;
            }
        }

        return $prunable;
    }

    /**
     * The ids of the opportunity's engagements, all expired and unconverted,
     * when it may be pruned, or null when it must be kept.
     *
     * @return int[]|null
     */
    protected function expiredEngagements(int $opportunityId, DateTimeInterface $now): ?array
    {
        $opportunity = $this->opportunities->find($opportunityId);
        if (!$opportunity instanceof Opportunity) {
            throw new \UnexpectedValueException('Opportunity datastore returned the wrong model.');
        }

        return $this->expiredUnderRule(
            $opportunity,
            $now,
            fn () => $this->hasIdentifyingMapping($opportunityId) || $this->hasCustomerLink($opportunityId),
            fn () => $this->engagements->getEngagementsForOpportunity($opportunityId),
            fn (Engagement $engagement) => $this->conversions->countAndWhere([
                ['column' => 'engagementId', 'operator' => '=', 'value' => $engagement->getId()],
            ]) > 0,
            fn (Engagement $engagement) => $this->expiry->isExpired($engagement, $now)
        );
    }

    /**
     * The prune rule, the one place it is written. The callables read what
     * the rule needs only when it gets that far, one opportunity at a time
     * or from records read for many at once.
     *
     * @param callable(): bool $isBound
     * @param callable(): iterable<Engagement> $engagementsOf
     * @param callable(Engagement): bool $isConverted
     * @param callable(Engagement): bool $isExpired
     * @return int[]|null
     */
    protected function expiredUnderRule(Opportunity $opportunity, DateTimeInterface $now, callable $isBound, callable $engagementsOf, callable $isConverted, callable $isExpired): ?array
    {
        if ($this->isRecent($now, $opportunity->getLastTriggered(), $opportunity->getCreatedDate(), $opportunity->getModifiedDate())) {
            return null;
        }

        if ($isBound()) {
            return null;
        }

        $expired = [];
        foreach ($engagementsOf() as $engagement) {
            if ($this->isRecent($now, $engagement->getCreatedDate(), $engagement->getModifiedDate())
                || $isConverted($engagement)
                || !$isExpired($engagement)) {
                return null;
            }

            $expired[] = $engagement->getId();
        }

        return $expired;
    }

    /**
     * Whether any of the moments falls inside the safety margin before $now.
     */
    protected function isRecent(DateTimeInterface $now, DateTimeInterface ...$moments): bool
    {
        foreach ($moments as $moment) {
            if ($moment->getTimestamp() > $now->getTimestamp() - self::SAFETY_MARGIN_SECONDS) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int[] $opportunityIds
     * @return CustomerOpportunity[]
     */
    protected function customerLinks(array $opportunityIds): array
    {
        /** @var CustomerOpportunity[] $links */
        $links = $this->customerOpportunities->andWhere([['column' => 'opportunityId', 'operator' => 'IN', 'value' => $opportunityIds]]);

        return $links;
    }

    protected function hasCustomerLink(int $opportunityId): bool
    {
        return $this->customerOpportunities->countAndWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ]) > 0;
    }

    protected function hasIdentifyingMapping(int $opportunityId): bool
    {
        /** @var Mapping[] $mappings */
        $mappings = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
        ]);

        foreach ($mappings as $mapping) {
            if (!self::isBookkeeping($mapping->getExternalType())) {
                return true;
            }
        }

        return false;
    }

    public static function isBookkeeping(string $externalType): bool
    {
        foreach (self::BOOKKEEPING_TYPE_PREFIXES as $prefix) {
            if (str_starts_with($externalType, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
