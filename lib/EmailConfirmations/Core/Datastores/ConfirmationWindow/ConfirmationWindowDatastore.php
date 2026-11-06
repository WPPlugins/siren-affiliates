<?php

namespace Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastore as ConfirmationWindowDatastoreInterface;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastoreHandler;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;

class ConfirmationWindowDatastore implements ConfirmationWindowDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(protected ConfirmationWindowDatastoreHandler $handler)
    {
        $this->datastoreHandler = $handler;
    }

    /** @inheritDoc */
    public function findForUser(int $userId): ?ConfirmationWindow
    {
        return $this->first('userId', $userId);
    }

    /** @inheritDoc */
    public function findForOrg(int $orgId): ?ConfirmationWindow
    {
        return $this->first('orgId', $orgId);
    }

    /** @inheritDoc */
    public function openedAtOrBefore(int $moment, int $limit, int $offset = 0): array
    {
        $rows = $this->handler->andWhere(
            [['column' => 'openedAt', 'operator' => '<=', 'value' => $moment]],
            max(1, $limit),
            $offset > 0 ? $offset : null,
            'openedAt',
            'ASC'
        );

        $windows = [];
        foreach ($rows as $row) {
            if ($row instanceof ConfirmationWindow) {
                $windows[] = $row;
            }
        }

        return $windows;
    }

    protected function first(string $column, int $value): ?ConfirmationWindow
    {
        $rows = $this->handler->andWhere(
            [['column' => $column, 'operator' => '=', 'value' => $value]],
            1,
            null,
            'id',
            'ASC'
        );

        foreach ($rows as $row) {
            if ($row instanceof ConfirmationWindow) {
                return $row;
            }
        }

        return null;
    }
}
