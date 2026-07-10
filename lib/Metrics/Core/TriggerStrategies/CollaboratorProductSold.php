<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Commerce\Events\SaleInitialized;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Models\Metric;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Translations\Core\Services\TranslationService;

class CollaboratorProductSold implements MetricTriggerStrategy
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected MetricTriggerService $metricTriggerService;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected CollaboratorDatastore $collaborators;
    protected OpportunityDatastore $opportunities;
    protected TranslationService $translator;

    public function __construct(
        MappingDatastore $mappings,
        LoggerStrategy $logger,
        MetricTriggerService $metricTriggerService,
        CollaboratorActiveDistributorService $activeDistributorService,
        OpportunityDatastore $opportunities,
        CollaboratorDatastore $collaborators,
        TranslationService $translator
    )
    {
        $this->opportunities = $opportunities;
        $this->collaborators = $collaborators;
        $this->activeDistributorService = $activeDistributorService;
        $this->metricTriggerService = $metricTriggerService;
        $this->logger = $logger;
        $this->mappings = $mappings;
        $this->translator = $translator;
    }

    public function getName(): string
    {
        return $this->translator->translate('Collaborator Product Sold');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Triggers a metric when someone purchases a product owned by one or more collaborators.');
    }

    public function getTriggeringEvents(): array
    {
        return [SaleInitialized::class];
    }

    /**
     * @return Mapping[]
     */
    protected function getProductMappings(SaleInitialized $event): array
    {
        //TODO: DUPLICATE CODE FRAGMENT. EXTRACT INTO SERVICE.
        $externalProducts = Arr::whereNotNull(Arr::pluck($event->getTransactionDetails(), 'externalId'));

        if (count($externalProducts) === 0) {
            return [];
        }

        try {
            $mappings = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => $event->getSource() . '_product'],
                ['column' => 'externalId', 'operator' => 'IN', 'value' => $externalProducts],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return $mappings;
    }


    /**
     * @param int      $collaboratorId
     * @param int|null $opportunityId The sale's opportunity id, threaded through so metric
     *                                 filters (e.g. skip-already-attributed) can apply.
     * @return Metric[]
     */
    protected function createOrUpdateMetrics(int $collaboratorId, ?int $opportunityId = null): array
    {
        $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaboratorId);

        if(empty($distributors)){
            return [];
        }

        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $result = [];
        foreach ($distributors as $distributor) {
            /** @var Distributor $distributor */
            $result = array_merge(
                $result,
                $this->metricTriggerService->triggerMetrics(
                    $distributor, $collaborator, $this->getId(), $opportunityId
                )
            );
        }
        return $result;
    }

    /**
     * Create or update metrics for each collaborator who is bound to the product.
     *
     * @param Event $event
     * @return array|Metric[]
     */
    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof SaleInitialized) {
            return [];
        }

        $mappings = $this->getProductMappings($event);
        $opportunityId = $event->getOpportunityId();
        $result = [];

        foreach($mappings as $mapping) {
            $collaboratorId = $mapping->getLocalId();
           $result = Arr::merge($result, $this->createOrUpdateMetrics($collaboratorId, $opportunityId));
        }

        return $result;
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'collaboratorProductSold';
    }
}