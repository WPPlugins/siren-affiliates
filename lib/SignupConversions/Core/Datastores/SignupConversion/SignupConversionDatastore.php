<?php

namespace Siren\SignupConversions\Core\Datastores\SignupConversion;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces\SignupConversionDatastore as SignupConversionDatastoreInterface;
use Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces\SignupConversionDatastoreHandler;
use Siren\SignupConversions\Core\Models\SignupConversion;

class SignupConversionDatastore implements SignupConversionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(protected SignupConversionDatastoreHandler $handler)
    {
        $this->datastoreHandler = $handler;
    }

    /** @inheritDoc */
    public function findUnclaimedForUser(int $userId): ?SignupConversion
    {
        $rows = $this->handler->andWhere(
            [
                ['column' => 'userId', 'operator' => '=', 'value' => $userId],
                ['column' => 'claimedAt', 'operator' => 'IS NULL', 'value' => null],
            ],
            1,
            null,
            'id',
            'ASC'
        );

        foreach ($rows as $row) {
            if ($row instanceof SignupConversion) {
                return $row;
            }
        }

        return null;
    }
}
