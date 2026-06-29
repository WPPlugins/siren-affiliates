<?php

namespace Siren\Roles\Strategies;

interface SirenUserValidationStrategy
{
    public function isSirenUser(int $userId): bool;
}