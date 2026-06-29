<?php

namespace Siren\Core\Core\Interfaces;

/**
 * Marker for registry items that declare a list of required argument keys.
 *
 * Calculation strategies (`EngagementCalculationStrategy`,
 * `MetricCalculationStrategy`) implement this so the program/distributor
 * edit picker can render one labeled input per required arg, and so the
 * REST save interceptor can validate that all required args were
 * supplied before persisting.
 *
 * Replaces `method_exists` reflection in {@see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor}:
 * the interceptor checks `instanceof HasRequiredArgs` rather than
 * dispatching on method presence.
 */
interface HasRequiredArgs
{
    /**
     * @return string[] Keys the implementer needs in its args bag.
     */
    public function getRequiredArgs(): array;
}
