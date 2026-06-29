<?php

namespace Siren\Collaborators\Core\Facades;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\CollaboratorAliases as CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Adapters\AliasAdapter;
use Siren\Collaborators\Core\Models\Alias;

/**
 * @method CollaboratorAliasesDatastore getContainedInstance()
 */
class CollaboratorAliases extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    protected function abstractInstance(): string
    {
        return CollaboratorAliasesDatastore::class;
    }

    /**
     * @inheritDoc
     */
    public static function getAliasForCollaborator(int $id, string $type, ?DateTime $before = null): Alias
    {
        return static::instance()->getContainedInstance()->getAliasForCollaborator($id, $type, $before);
    }

    /**
     * @inheritDoc
     */
    public static function getAliasByCode(string $code, string $type, ?DateTime $before = null): Alias
    {
        return static::instance()->getContainedInstance()->getAliasByCode($code, $type, $before);
    }

    protected function getModelAdapterInstance(): string
    {
        return AliasAdapter::class;
    }
}