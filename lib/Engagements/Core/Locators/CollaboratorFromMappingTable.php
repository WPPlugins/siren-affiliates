<?php

namespace Siren\Engagements\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocator;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

class CollaboratorFromMappingTable implements CollaboratorLocator
{
    protected ?string $externalId = null;
    protected ?string $externalType = null;
    protected MappingDatastore $mappingDatastore;
    protected OpportunityCreateOrUpdateService $opportunityService;
    protected LoggerStrategy $logger;
    protected CollaboratorDatastore $collaboratorDatastore;

    public function __construct(MappingDatastore $mappingDatastore, CollaboratorDatastore $collaboratorDatastore, LoggerStrategy $logger)
    {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->logger = $logger;
        $this->mappingDatastore = $mappingDatastore;
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorId(): ?int
    {
        if (!$this->externalId || !$this->externalType) {
            return null;
        }

        try {
            $mapping = $this->mappingDatastore->getByExternalId($this->externalId, $this->externalType, 'collaborator');

            /** @var Collaborator $collaborator */
            $collaborator = $this->collaboratorDatastore->find($mapping->getLocalId());

            return $collaborator->getId();
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    /**
     * Sets the external identifier for mapping table lookups.
     *
     * @param string|int $externalId The external identifier.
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
        return 'collaborator_from_mapping_table';
    }
}