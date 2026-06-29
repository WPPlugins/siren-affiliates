<?php

namespace Siren\Engagements\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Events\ModelsMerged;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Adapters\EngagementAdapter;
use Siren\Engagements\Core\Models\Engagement;

//TODO: THIS IS VERY SIMILAR TO ENGAGEMENT MERGER SERVICE. PROBABLY SHOULD ABSTRACT THIS SOMEHOW.
class EngagementMergerService
{
    protected LoggerStrategy $logger;
    protected EngagementAdapter $adapter;
    protected EngagementDatastore $datastore;
    protected EventStrategy $event;
    protected DateFormatterService $dateFormatterService;

    public function __construct(EngagementAdapter $adapter, EngagementDatastore $datastore, LoggerStrategy $loggerStrategy, EventStrategy $eventStrategy, DateFormatterService $dateFormatterService)
    {
        $this->event = $eventStrategy;
        $this->adapter = $adapter;
        $this->datastore = $datastore;
        $this->logger = $loggerStrategy;
        $this->dateFormatterService = $dateFormatterService;
    }

    private function mergeEngagement(array $acc, Engagement $engagementToMerge)
    {
        if (empty($acc)) {
            return $this->adapter->toArray($engagementToMerge);
        }

        $aCreatedDate = Arr::get($acc, 'createdDate', $engagementToMerge->getCreatedDate());
        $bCreatedDate = $engagementToMerge->getCreatedDate();
        $acc['dateCreated'] = $this->dateFormatterService->getDateStringOrNull($this->getOldestDate($aCreatedDate, $bCreatedDate));

        $acc['id'] = $this->getOldestId($acc, $engagementToMerge);
        $acc['status'] = $this->resolveStatus(Arr::get($acc, 'status', 'active'), $engagementToMerge->getStatus());
        $acc['score'] += $engagementToMerge->getScore();

        return $acc;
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
     * @param array $acc
     * @param Engagement $engagement
     * @return array|Engagement
     */
    private function getOlderItem(array $acc, Engagement $engagement)
    {
        $aCreatedDate = Arr::get($acc, 'createdDate', $engagement->getCreatedDate());
        $bCreatedDate = $engagement->getCreatedDate();
        $oldestDate = $this->getOldestDate($aCreatedDate, $bCreatedDate);

        return $aCreatedDate === $oldestDate ? $acc : $engagement;
    }

    /**
     * @param array $acc
     * @param Engagement $engagement
     * @return int
     */
    private function getOldestId(array $acc, Engagement $engagement): int
    {
        $olderItem = $this->getOlderItem($acc, $engagement);

        return is_array($olderItem) ? Arr::get($olderItem,'id'): $olderItem->getId();
    }

    /**
     * @param Engagement $engagement
     * @param Engagement[] $engagementsToDelete
     * @return void
     */
    private function updateModels(Engagement $engagement, array $engagementsToDelete): void
    {
        try {
            $this->datastore->update($engagement->getId(), $this->adapter->toArray($engagement));

            // Delete excess opportunities.
            foreach($engagementsToDelete as $engagementToDelete){
                $this->datastore->delete($engagementToDelete->getId());
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Merges multiple engagement models into a single consolidated engagement by combining their scores and preserving the oldest creation date and ID.
     *
     * @param Engagement ...$engagements The engagement models to merge.
     * @return Engagement The merged engagement model with updated attributes.
     * @see ModelsMerged
     */
    public function mergeEngagements(Engagement ...$engagements): Engagement
    {
        $merged = Arr::reduce(
            $engagements,
            fn(array $acc, Engagement $engagement) => $this->mergeEngagement($acc, $engagement), []
        );

        $merged = $this->adapter->toModel($merged);
        $original = Arr::find($engagements, fn(Engagement $engagement) => $engagement->getId() === $merged->getId());
        $modelsToRemove = Arr::filter($engagements, fn(Engagement $engagement) => $engagement->getId() !== $merged->getId());

        $this->updateModels($merged, $modelsToRemove);
        $this->event->broadcast(new ModelsMerged($original, $merged, $modelsToRemove));

        return $merged;
    }
}