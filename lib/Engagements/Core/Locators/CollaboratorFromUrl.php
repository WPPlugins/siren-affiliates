<?php

namespace Siren\Engagements\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocator;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Http\Core\Interfaces\HttpRequestContext;

class CollaboratorFromUrl implements CollaboratorLocator
{
    protected ConfigDatastore $config;
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected CollaboratorAliasesDatastore $collaboratorAliases;
    protected HttpRequestContext $request;

    public function __construct(
        ConfigDatastore               $config,
        CollaboratorAliasesDatastore  $collaboratorAliases,
        CollaboratorDatastore         $collaborators,
        LoggerStrategy                $logger,
        HttpRequestContext            $request
    ) {
        $this->config = $config;
        $this->collaborators = $collaborators;
        $this->collaboratorAliases = $collaboratorAliases;
        $this->logger = $logger;
        $this->request = $request;
    }

    protected function getCollaboratorReferenceKey(): string
    {
        return (string)$this->config->getConfigValue('collaborator', 'urlReference', 'key', 'ref');
    }

    protected function locateCollaborator(string $trackingId): ?Collaborator
    {
        try {
            $alias = $this->collaboratorAliases->getAliasByCode($trackingId, 'tracking');
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($alias->getCollaboratorId());

            return $collaborator;
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Attempt to find the collaborator by the reference URL.
     *
     * @return ?int
     */
    public function getCollaboratorId(): ?int
    {
        $key = $this->getCollaboratorReferenceKey();
        $trackingId = $this->request->getQueryParam($key);

        if (!$trackingId) {
            return null;
        }

        $collaborator = $this->locateCollaborator($trackingId);

        if ($collaborator) {
            return $collaborator->getId();
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_from_url';
    }
}
