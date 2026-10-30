<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\SignupFormProgramIds;

/**
 * The programs, distributors and groups exactly as the token names them.
 */
class ClaimedSignupFormProgramIds implements SignupFormProgramIds
{
    public function programIds(array $claims): mixed
    {
        return $claims['programIds'] ?? null;
    }

    public function distributorIds(array $claims): mixed
    {
        return $claims['distributorIds'] ?? null;
    }

    public function groupIds(array $claims): mixed
    {
        return $claims['groupIds'] ?? null;
    }
}
