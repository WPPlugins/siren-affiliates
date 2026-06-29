<?php

namespace Siren\Engagements\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocator;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorFromAlias implements CollaboratorLocator
{
    protected string $alias;
    protected CollaboratorDatastore $collaborators;
    protected CollaboratorAliasesDatastore $collaboratorAliases;

    public function __construct(CollaboratorAliasesDatastore $collaboratorAliases,CollaboratorDatastore $collaborators)
    {
        $this->collaboratorAliases = $collaboratorAliases;
        $this->collaborators = $collaborators;
    }

    /**
     * @param string $alias
     * @return $this
     */
    public function setAlias(string $alias)
    {
        $this->alias = $alias;

        return $this;
    }

    protected function locateCollaborator(): ?Collaborator
    {
        try {
            $alias = $this->collaboratorAliases->getAliasByCode($this->alias, 'coupon');
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($alias->getCollaboratorId());

            return $collaborator;
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorId(): ?int
    {
        $collaborator = $this->locateCollaborator();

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
        return 'collaborator_from_alias';
    }
}