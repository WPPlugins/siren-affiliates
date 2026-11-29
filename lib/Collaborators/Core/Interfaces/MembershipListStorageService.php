<?php

namespace Siren\Collaborators\Core\Interfaces;

interface MembershipListStorageService
{
    public function get(string $id): ?MembershipList;

    /**
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * @return MembershipList[] In the order the lists were registered.
     */
    public function getAll(): array;
}
