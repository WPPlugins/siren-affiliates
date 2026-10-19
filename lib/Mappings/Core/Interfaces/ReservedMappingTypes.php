<?php

namespace Siren\Mappings\Core\Interfaces;

/**
 * External types the mapping routes may not write or remove, because another
 * flow owns them.
 *
 * On Siren Cloud a collaborator's `user` mapping is the link between a Siren
 * account and the collaborator. Only the account linking flows write it, after
 * the person proves the link is theirs. On WordPress a `user` mapping names a
 * site user an admin picks, so nothing is reserved there.
 *
 * @see \Siren\Mappings\Service\Rest\CreateMapping
 * @see \Siren\Mappings\Service\Rest\DeleteMappings
 */
interface ReservedMappingTypes
{
    /**
     * @return string[] External types the routes refuse.
     */
    public function reservedExternalTypes(): array;
}
