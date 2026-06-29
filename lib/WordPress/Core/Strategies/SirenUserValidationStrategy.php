<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Roles\Enums\Roles;
use Siren\Roles\Strategies\SirenUserValidationStrategy as SirenUserValidationStrategyInterface;

class SirenUserValidationStrategy implements SirenUserValidationStrategyInterface
{
    public function isSirenUser(int $userId): bool
    {
        $userId = get_user_by('id', $userId);

        if (!$userId) {
            return false;
        }

        foreach (Roles::getValues() as $role) {
            if (user_can($userId, $role)) {
                return true;
            }
        }

        return false;
    }
}