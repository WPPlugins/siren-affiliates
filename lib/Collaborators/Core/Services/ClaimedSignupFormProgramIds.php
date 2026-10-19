<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\SignupFormProgramIds;

/**
 * The programs exactly as the token names them.
 */
class ClaimedSignupFormProgramIds implements SignupFormProgramIds
{
    public function programIds(array $claims): mixed
    {
        return $claims['programIds'] ?? null;
    }
}
