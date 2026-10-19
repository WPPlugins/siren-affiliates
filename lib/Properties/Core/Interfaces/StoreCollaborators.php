<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * Whether a collaborator belongs to the store whose request is running.
 *
 * A connected store may act only for its own collaborators, such as spending
 * their store credit for an order it sends. On a platform with one store, and
 * for work no store started, every collaborator is the store's.
 */
interface StoreCollaborators
{
    public function belongsToCurrentStore(int $collaboratorId): bool;
}
