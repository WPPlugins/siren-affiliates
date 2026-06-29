<?php

namespace Siren\Opportunities\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

class OpportunityFromMappingTable implements OpportunityLocator
{
    /**
     * @var null|string|int
     */
    protected $externalId = null;
    protected ?string $externalType = null;
    protected MappingDatastore $mappingDatastore;
    protected OpportunityCreateOrUpdateService $opportunityService;
    protected LoggerStrategy $logger;

    public function __construct(MappingDatastore $mappingDatastore, OpportunityCreateOrUpdateService $opportunityService, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->opportunityService = $opportunityService;
        $this->mappingDatastore = $mappingDatastore;
    }

    /**
     * @inheritDoc
     */
    public function getOpportunityId(): ?int
    {
        if (!$this->externalId || !$this->externalType) {
            return null;
        }

        try {
            $assumedOpportunityId = $this->mappingDatastore
                ->getByExternalId($this->externalId, $this->externalType, 'opportunity')
                ->getLocalId();
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        $opportunity = $this->opportunityService->getOpportunity($assumedOpportunityId ?? null);

        return $opportunity ? $opportunity->getId() : null;
    }

    /**
     * Sets the external identifier used to locate the opportunity.
     *
     * @param string|int|null $externalId
     * @return $this
     */
    public function setExternalId($externalId)
    {
        $this->externalId = $externalId;

        return $this;
    }

    /**
     * Sets the external type identifier for mapping table lookups.
     *
     * @param string $type The external type identifier.
     * @return $this
     */
    public function setExternalType(string $type)
    {
        $this->externalType = $type;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_from_mapping_table';
    }
}