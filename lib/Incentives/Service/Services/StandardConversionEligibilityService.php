<?php

namespace Siren\Incentives\Service\Services;

use Siren\Programs\Core\Models\Program;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;

/**
 * Standard eligibility check based on configured conversion types.
 */
class StandardConversionEligibilityService
{
    protected IncentiveConfigDatastore $incentiveConfigDatastore;

    public function __construct(IncentiveConfigDatastore $incentiveConfigDatastore)
    {
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
    }

    public function shouldRun(Program $program, array $allowedConversionTypes): bool
    {
        $types = $this->incentiveConfigDatastore->getConfig($program->getId(), 'activeConversionTypes');

        // If no types are set, the incentive should not run.
        if (empty($types)) {
            return false;
        }

        return !empty(array_intersect(json_decode($types, true), $allowedConversionTypes));
    }
}
