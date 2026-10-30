<?php

namespace Siren\TermsAcceptances\Core\Datastores\TermsAcceptance;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastore as TermsAcceptanceDatastoreInterface;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastoreHandler;
use Siren\TermsAcceptances\Core\Models\TermsAcceptance;

class TermsAcceptanceDatastore implements TermsAcceptanceDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(protected TermsAcceptanceDatastoreHandler $handler)
    {
        $this->datastoreHandler = $handler;
    }

    /** @inheritDoc */
    public function getByOrg(int $orgId): array
    {
        $rows = $this->handler->andWhere(
            [['column' => 'orgId', 'operator' => '=', 'value' => $orgId]],
            null,
            null,
            'id',
            'ASC'
        );

        return array_values(array_filter($rows, fn($row): bool => $row instanceof TermsAcceptance));
    }
}
