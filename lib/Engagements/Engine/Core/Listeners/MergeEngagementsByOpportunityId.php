<?php

namespace Siren\Engagements\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\ModelsMerged;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Adapters\EngagementAdapter;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\Services\EngagementMergerService;
use Siren\Opportunities\Core\Models\Opportunity;

//TODO: IT WOULD BE GOOD IF THIS RAN AS A BACKGROUND TASK INSTEAD OF IN THE CURRENT REQUEST.

/**
 * @extends CanHandle<ModelsMerged>
 */
class MergeEngagementsByOpportunityId implements CanHandle
{
    protected EngagementDatastore $engagements;
    protected EngagementMergerService $engagementMergerService;
    protected LoggerStrategy $logger;
    protected EngagementAdapter $adapter;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        EngagementMergerService $engagementMergerService,
        LoggerStrategy $loggerStrategy,
        EngagementAdapter $adapter
    )
    {
        $this->adapter = $adapter;
        $this->logger = $loggerStrategy;
        $this->engagements = $engagementDatastore;
        $this->engagementMergerService = $engagementMergerService;
    }

    /**
     * @param Engagement ...$engagements
     * @return Engagement[][]
     */
    protected function getEngagementGroups(Engagement ...$engagements): array
    {
       return Arr::group($engagements, 'collaboratorId','programId');
    }

    /**
     * @param int $opportunityId
     * @param ...$engagements
     * @return Engagement[]
     */
    protected function setOpportunityIds(int $opportunityId, ...$engagements): array
    {
        $result = [];
        foreach($engagements as $engagement){
            $data = $this->adapter->toArray($engagement);
            $data['opportunityId'] = $opportunityId;
            $result[] = $this->adapter->toModel($data);
        }

        return $result;
    }

    /**
     * Handles opportunity model merges by moving every engagement of the removed opportunities to the one that is left.
     *
     * - Active engagements are consolidated: this listener retrieves all active engagements across the merged opportunity IDs, updates their opportunityId to the merged model's ID, groups them by collaboratorId and programId, then merges each group into a single engagement record.
     * - Every other engagement, such as one that already earned its conversion, or one that ended or was cancelled, keeps its row, id, score, status and dates. Only its opportunityId changes. Conversions name the engagement they came from, so these are never merged or deleted, and no event is raised for them, so nothing is scored or sent again. The merger deletes the removed opportunities, and without this they would point at an opportunity that no longer exists.
     *
     * @param ModelsMerged $event The event containing the merged opportunity model and removed models.
     * @return void
     *
     * @see EngagementMergerService::mergeEngagements()
     */
    public function handle(Event $event): void
    {
        $model = $event->getMergedModel();
        if($model instanceof Opportunity){
            $removedIds = Arr::pluck($event->getRemovedModels(),'id');
            $this->moveInactiveEngagements($removedIds, $model->getId());

            $opportunityIds = $removedIds;
            $opportunityIds[] = $model->getId();
            try {
                $engagements = $this->engagements->andWhere([
                    ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $opportunityIds],
                    ['column' => 'status', 'operator' => '=', 'value' => 'active']
                ]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return;
            }

            if(empty($engagements)){
                return;
            }

            // Mutate the model object so items all have the same opportunity ID.
            $engagements = $this->setOpportunityIds($model->getId(), ...$engagements);

            // Groups the items by the program ID and collaborator ID.
            $engagementGroups = $this->getEngagementGroups(...$engagements);

            // Loop through the groups of engagements, and merge them into a single record.
            foreach($engagementGroups as $group){
                $this->engagementMergerService->mergeEngagements(...$group);
            }
        }
    }

    /**
     * Points every engagement on the removed opportunities that is not active at the opportunity that is left.
     *
     * @param array<int|string> $removedIds
     */
    protected function moveInactiveEngagements(array $removedIds, int $survivorId): void
    {
        $removedIds = array_values(array_filter(array_map('intval', $removedIds), fn(int $id) => $id > 0 && $id !== $survivorId));

        if ($removedIds === []) {
            return;
        }

        try {
            /** @var Engagement[] $engagements */
            $engagements = $this->engagements->andWhere([
                ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $removedIds],
                ['column' => 'status', 'operator' => '!=', 'value' => 'active']
            ]);

            foreach ($engagements as $engagement) {
                $this->engagements->update($engagement->getId(), ['opportunityId' => $survivorId]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}