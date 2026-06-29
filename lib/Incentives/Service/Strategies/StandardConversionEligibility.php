<?php

namespace Siren\Incentives\Service\Strategies;

use Siren\Programs\Core\Models\Program;
use Siren\Incentives\Core\Interfaces\ConversionEligibilityStrategy;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;

/**
 * Standard eligibility check based on configured conversion types.
 */
class StandardConversionEligibility implements ConversionEligibilityStrategy
{
    protected IncentiveConfigDatastore $incentiveConfigDatastore;
    protected array $allowedConversionTypes;

    public function __construct(
        IncentiveConfigDatastore $incentiveConfigDatastore,
        array $allowedConversionTypes
    ) {
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
        $this->allowedConversionTypes = $allowedConversionTypes;
    }

    public function shouldRun(Program $program): bool
    {
        $types = $this->incentiveConfigDatastore->getConfig($program->getId(), 'activeConversionTypes');
        $allowed = $this->allowedConversionTypes;

        // If no types are set, the incentive should not run.
        if (empty($types)) {
            return false;
        }

        return !empty(array_intersect(json_decode($types, true), $allowed));
    }
}
