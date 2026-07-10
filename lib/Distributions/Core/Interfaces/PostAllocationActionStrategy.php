<?php

namespace Siren\Distributions\Core\Interfaces;

use Siren\Distributions\Core\Models\Allocation;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Side-effect strategies that fire after {@see \Siren\Distributions\Core\Events\AllocationCompleted},
 * scoped to the distributor that owns the allocation. Twin of
 * {@see \Siren\Programs\Core\Interfaces\PostConversionActionStrategy} on the program side —
 * same shape, different binding (distributor instead of program), different trigger event.
 *
 * Same dispatch contract: registered on
 * {@see \Siren\Distributions\Core\Events\PostAllocationActionRegistryInitiated} (lazily, the
 * first time the registry is consulted), bound through
 * `distributor_post_allocation_actions`, and dispatched by
 * {@see \Siren\Distributions\Core\Listeners\DispatchPostAllocationActions} on every
 * `AllocationCompleted` for a distributor that has rows in the junction. Empty registry /
 * empty junction = zero behavior change.
 */
interface PostAllocationActionStrategy
{
    /**
     * @return string Display name shown in the operator UI when binding the action to a distributor.
     */
    public function getName(): string;

    /**
     * @return string Operator-facing description of what the action does.
     */
    public function getDescription(): string;

    /**
     * Executes the side effect for the given completed allocation under the given distributor.
     *
     * Errors should be logged and swallowed — one action's failure must not prevent sibling
     * actions on the same allocation from running.
     */
    public function execute(Allocation $allocation, Distributor $distributor): void;

    /**
     * @return string Unique identifier — used in the junction's `actionType` column, as the
     *                recipe round-trip type, and in REST responses. Must be camelCase to match
     *                existing Siren conventions.
     */
    public static function getId(): string;
}
