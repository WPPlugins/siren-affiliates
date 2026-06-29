<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Programs\Core\Models\Program;

/**
 * Strategy for determining if an incentive should run for a program.
 */
interface ConversionEligibilityStrategy
{
    /**
     * Determine if the incentive should run for the given program.
     *
     * @param Program $program
     * @return bool
     */
    public function shouldRun(Program $program): bool;
}
