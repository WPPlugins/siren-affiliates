<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;

/**
 * Signup form binding for a platform with one organization. There is nothing
 * to stamp and nothing to bind.
 */
class NullSignupFormTenantBinding implements SignupFormTenantBinding
{
    /** @inheritDoc */
    public function getClaims(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function bind(array $claims): void
    {
    }
}
