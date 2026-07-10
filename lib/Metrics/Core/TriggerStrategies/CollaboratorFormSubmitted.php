<?php

namespace Siren\Metrics\Core\TriggerStrategies;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Commerce\Events\LeadInitialized;
use Siren\Commerce\Events\SaleInitialized;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\Services\CollaboratorActiveDistributorService;
use Siren\Metrics\Core\Services\MetricTriggerService;
use Siren\Translations\Core\Services\TranslationService;

class CollaboratorFormSubmitted implements MetricTriggerStrategy
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected CollaboratorActiveDistributorService $activeDistributorService;
    protected MetricTriggerService $metricTriggerService;
    protected CollaboratorDatastore $collaborators;
    protected TranslationService $translator;

    public function __construct(
        MappingDatastore $mappings,
        LoggerStrategy $logger,
        CollaboratorActiveDistributorService $activeDistributorService,
        MetricTriggerService $metricTriggerService,
        CollaboratorDatastore $collaborators,
        TranslationService $translator
    ) {
        $this->metricTriggerService = $metricTriggerService;
        $this->activeDistributorService = $activeDistributorService;
        $this->logger = $logger;
        $this->mappings = $mappings;
        $this->collaborators = $collaborators;
        $this->translator = $translator;
    }

    public function getName(): string
    {
        return $this->translator->translate('Collaborator Form Submitted');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Awards credit when a collaborator can be associated with a form submission');
    }

    public function getTriggeringEvents(): array
    {
        return [LeadInitialized::class, SaleInitialized::class];
    }

    /**
     * @param LeadInitialized|SaleInitialized $event
     * @return Mapping[]
     */
    protected function getFormMappings($event): array
    {
        if (!$event->getBindingId() || !$event->getType()) {
            return [];
        }

        $externalType = $event->getType();
        $bindingId = $event->getBindingId();

        // Extract form ID from composite binding ID (format: formId__entryId)
        $formId = $bindingId;
        if (strpos($bindingId, '__') !== false) {
            $parts = explode('__', $bindingId);
            $formId = $parts[0];
        }

        try {
            // First, check for entry-level mappings (exact match on composite ID)
            $mappings = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => $externalType],
                ['column' => 'externalId', 'operator' => '=', 'value' => $bindingId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]);

            // If no entry-level mappings found, check for form-level mappings
            if (empty($mappings) && $formId !== $bindingId) {
                $mappings = $this->mappings->andWhere([
                    ['column' => 'externalType', 'operator' => '=', 'value' => $externalType],
                    ['column' => 'externalId', 'operator' => '=', 'value' => $formId],
                    ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return $mappings;
    }

    /**
     * @param int      $collaboratorId
     * @param int|null $opportunityId The lead/sale's opportunity id, threaded through so metric
     *                                 filters (e.g. skip-already-attributed) can apply.
     * @return array
     */
    protected function createOrUpdateMetrics(int $collaboratorId, ?int $opportunityId = null): array
    {
        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $distributors = $this->activeDistributorService->getActiveDistributorIds($this->getId(), $collaborator->getId());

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

    public function maybeCreateOrUpdateMetrics(Event $event): array
    {
        if (!$event instanceof LeadInitialized && !$event instanceof SaleInitialized) {
            return [];
        }

        $mappings = $this->getFormMappings($event);
        $opportunityId = $event->getOpportunityId();
        $result = [];

        foreach ($mappings as $mapping) {
            $collaboratorId = $mapping->getLocalId();
            $result = Arr::merge($result, $this->createOrUpdateMetrics($collaboratorId, $opportunityId));
        }

        return $result;
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'collaboratorFormSubmitted';
    }
}
