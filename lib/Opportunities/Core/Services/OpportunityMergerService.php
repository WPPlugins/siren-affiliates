<?php

namespace Siren\Opportunities\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Events\ModelsMerged;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Adapters\OpportunityAdapter;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityMergerService
{
    protected OpportunityAdapter $adapter;
    protected DateFormatterService $dateFormatterService;
    protected EventStrategy $event;
    protected OpportunityDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(
        OpportunityAdapter $adapter,
        DateFormatterService $dateFormatterService,
        OpportunityDatastore $datastore,
        EventStrategy $event,
        LoggerStrategy $loggerStrategy
    )
    {
        $this->logger = $loggerStrategy;
        $this->event = $event;
        $this->dateFormatterService = $dateFormatterService;
        $this->adapter = $adapter;
        $this->datastore = $datastore;
    }

    /**
     * Gets the most recent of two given dates.
     * @param string|DateTime $aDate
     * @param DateTime $bDate
     * @return DateTime
     */
    private function getMostRecentDate($aDate, DateTime $bDate): DateTime
    {
        $aDate = $aDate instanceof DateTime ? $aDate : $this->dateFormatterService->getDateTimeOrNull($aDate);

        return max($aDate, $bDate);
    }

    /**
     * Gets the most recent of two given dates.
     * @param string|DateTime $aDate
     * @param DateTime $bDate
     * @return DateTime
     */
    private function getOldestDate($aDate, DateTime $bDate): DateTime
    {
        $aDate = $aDate instanceof DateTime ? $aDate : $this->dateFormatterService->getDateTimeOrNull($aDate);

        return min($aDate, $bDate);
    }

    /**
     * Resolves the opportunity status based on the status of the given items.
     *
     * @param string $aStatus
     * @param string $bStatus
     * @return string
     */
    private function resolveStatus(string $aStatus, string $bStatus): string
    {
        //TODO: PROBABLY NEED TO MAKE THIS EXTENDABLE SOMEHOW. STATUSES HAVE AN IMPLIED "ORDER" THAT SHOULD BE CONSIDERED.
        if ($aStatus === 'active' || $bStatus === 'active') {
            return 'active';
        }

        return 'inactive';
    }

    /**
     * @param array $acc
     * @param Opportunity $opportunity
     * @return array|Opportunity
     */
    private function getOlderItem(array $acc, Opportunity $opportunity)
    {
        $aCreatedDate = Arr::get($acc, 'createdDate', $opportunity->getCreatedDate());
        $bCreatedDate = $opportunity->getCreatedDate();
        $oldestDate = $this->getOldestDate($aCreatedDate, $bCreatedDate);

        return $aCreatedDate === $oldestDate ? $acc : $opportunity;
    }

    /**
     * @param array $acc
     * @param Opportunity $opportunity
     * @return int
     */
    private function getOldestId(array $acc, Opportunity $opportunity): int
    {
        $olderItem = $this->getOlderItem($acc, $opportunity);

        return is_array($olderItem) ? Arr::get($olderItem,'id'): $olderItem->getId();
    }

    /**
     * @param array{id:int, status:string, lastTriggered:string, dateCreated:string, dateModified:string} $acc
     * @param Opportunity $opportunityToMerge
     * @return array{id:int, status:string, lastTriggered:string, dateCreated:string, dateModified:string}
     */
    private function mergeOpportunity(array $acc, Opportunity $opportunityToMerge): array
    {
        if (empty($acc)) {
            return $this->adapter->toArray($opportunityToMerge);
        }

        $aLastTriggered = Arr::get($acc, 'lastTriggered', $opportunityToMerge->getLastTriggered());
        $bLastTriggered = $opportunityToMerge->getLastTriggered();
        $acc['lastTriggered'] = $this->dateFormatterService->getDateStringOrNull($this->getMostRecentDate($aLastTriggered, $bLastTriggered));


        $aCreatedDate = Arr::get($acc, 'createdDate', $opportunityToMerge->getCreatedDate());
        $bCreatedDate = $opportunityToMerge->getCreatedDate();
        $acc['dateCreated'] = $this->dateFormatterService->getDateStringOrNull($this->getOldestDate($aCreatedDate, $bCreatedDate));

        $acc['id'] = $this->getOldestId($acc, $opportunityToMerge);

        $acc['status'] = $this->resolveStatus(Arr::get($acc, 'status', 'active'), $opportunityToMerge->getStatus());

        return $acc;
    }

    /**
     * @param Opportunity $opportunity
     * @param Opportunity[] $opportunitiesToDelete
     * @return void
     */
    private function updateModels(Opportunity $opportunity, array $opportunitiesToDelete): void
    {
        try {
            $this->datastore->update($opportunity->getId(), $this->adapter->toArray($opportunity));

            // Delete excess opportunities.
            foreach($opportunitiesToDelete as $opportunityToDelete){
                $this->datastore->delete($opportunityToDelete->getId());
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Takes the provided opportunities, and merges them together.
     *
     * @return Opportunity The merged result.
     * @param Opportunity ...$opportunities The opportunities to be merged
     */
    public function mergeOpportunities(Opportunity ...$opportunities): Opportunity
    {
        $merged = Arr::reduce(
            $opportunities,
            fn(array $acc, Opportunity $opportunity) => $this->mergeOpportunity($acc, $opportunity), []
        );

        $merged = $this->adapter->toModel($merged);
        $original = Arr::find($opportunities, fn(Opportunity $opportunity) => $opportunity->getId() === $merged->getId());
        $modelsToRemove = Arr::filter($opportunities, fn(Opportunity $opportunity) => $opportunity->getId() !== $merged->getId());

        $this->updateModels($merged, $modelsToRemove);
        $this->event->broadcast(new ModelsMerged($original, $merged, $modelsToRemove));

        return $merged;
    }
}