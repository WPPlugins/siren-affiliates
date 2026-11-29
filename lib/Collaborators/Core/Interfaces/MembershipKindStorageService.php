<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Interfaces\MembershipKind;

interface MembershipKindStorageService
{
    /**
     * @param string $id
     * @return MembershipKind|null
     */
    public function get(string $id): ?MembershipKind;

    /**
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * @return MembershipKind[]
     */
    public function getAll(): array;
}
