<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Interfaces\ProgramNameAudience;

/**
 * Every caller reads program names. The binding on WordPress, whose
 * collaborator portal stays as it is (A175).
 */
class EveryoneReadsProgramNames implements ProgramNameAudience
{
    public function readsProgramNames(): bool
    {
        return true;
    }
}
