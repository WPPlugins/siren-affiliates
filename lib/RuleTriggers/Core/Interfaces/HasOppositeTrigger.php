<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * A rule trigger that has an opposite: the happening that undoes it for the
 * same person, such as "starts matching a condition set" and "stops
 * matching a condition set" (N665).
 *
 * A consumer reads the marker to offer an undo. An enroller that adds a
 * person on one half can take them out again on the other half.
 *
 * Both halves implement the marker and name each other. The registry
 * refuses a fill where a trigger names an opposite that isn't registered,
 * isn't marked, or doesn't name it back
 * ({@see \Siren\RuleTriggers\Service\Services\RuleTriggerRegistryService}),
 * by throwing `LogicException` that names both ids, so a broken pair is a
 * failed boot under the bound `RuleTriggerBootPolicy` and never a quiet undo
 * that never fires. A trigger can't be its own opposite.
 *
 * Variant triggers ({@see HasRuleTriggerVariants}) don't take the marker.
 */
interface HasOppositeTrigger
{
    /** The id of the trigger that undoes this one, such as `condition_set_left`. */
    public function getOppositeTriggerId(): string;
}
