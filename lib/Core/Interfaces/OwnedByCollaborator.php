<?php

namespace Siren\Core\Interfaces;

/**
 * A record that belongs to exactly one collaborator.
 *
 * Models implement this so the record-ownership middleware can ask any of
 * them who the owner is without knowing the model.
 *
 * @see \Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory::forRecord()
 */
interface OwnedByCollaborator
{
    public function getCollaboratorId(): int;
}
