<?php

namespace Siren\Engagements\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;

/**
 * `coupon:CODE` from the collaborator's coupon alias, where Siren keeps no
 * coupon records, as on a connected site.
 */
class AliasCouponCodeHolder implements CouponCodeHolder
{
    public function __construct(protected CollaboratorAliasesDatastore $aliases)
    {
    }

    public function soleHolderOf(string $code): ?int
    {
        try {
            return $this->aliases->getAliasByCode($code, CouponAliasType::TYPE)->getCollaboratorId();
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }
    }
}
