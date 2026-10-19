<?php

namespace Siren\Users\Service\Services;

use Siren\Mappings\Core\Interfaces\ReservedMappingTypes;

/**
 * Where Siren accounts exist, a collaborator's `user` mapping is the link to
 * an account. The mapping routes can't write or remove it. Only the account
 * linking flows do, after the person proves the link is theirs.
 *
 * @see CollaboratorAccountLinks
 */
class AccountLinkMappingTypes implements ReservedMappingTypes
{
    public const ACCOUNT_LINK_TYPE = 'user';

    public function reservedExternalTypes(): array
    {
        return [self::ACCOUNT_LINK_TYPE];
    }
}
