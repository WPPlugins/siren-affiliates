<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Programs\Core\Models\Program;

/**
 * Side-effect strategies that fire after `ConversionApproved`, scoped to the program the
 * approved conversion belongs to. Bound program ↔ action via {@see ProgramPostConversionAction}.
 *
 * Twin of {@see \Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy} on the
 * distribution side. A registry-backed strategy that gates post-approval side effects — a
 * sibling in shape to the engagement-creation customer filters, which live in the Plus tier
 * (no link here: Core must not reference lib/Plus).
 *
 * Strategies are registered on {@see PostConversionActionRegistryInitiated} (lazily, the first
 * time the registry is consulted), bound to programs through the
 * `program_post_conversion_actions` junction, and dispatched by
 * {@see DispatchPostConversionActions} on every `ConversionApproved` for a program that has
 * any rows in the junction. Empty registry / empty junction = zero behavior change for the
 * caller — strategies opt programs in, the registry never fires unsolicited.
 *
 * Why a registered strategy and not a generic config flag: the action set is finite, audited,
 * and tier-gated (Lite never registers any). Recipes round-trip the action *type* string;
 * unknown types surface as `MISSING_CAPABILITY` so a recipe authored against Essentials
 * surfaces a clear error on Lite instead of silently doing nothing.
 */
interface PostConversionActionStrategy
{
    /**
     * @return string Display name shown in the operator UI when binding the action to a program.
     */
    public function getName(): string;

    /**
     * @return string Operator-facing description of what the action does.
     */
    public function getDescription(): string;

    /**
     * Executes the side effect for the given approved conversion under the given program.
     *
     * Strategies may inspect the conversion's engagement (collaborator id, opportunity id,
     * timing) to decide what work to do; the program is provided for tier/policy decisions.
     * Errors should be logged and swallowed — one action's failure must not prevent sibling
     * actions on the same conversion from running.
     */
    public function execute(Conversion $conversion, Program $program): void;

    /**
     * @return string Unique identifier — used in the junction's `actionType` column, as the
     *                recipe round-trip type, and in REST responses. Must be camelCase to match
     *                existing Siren conventions (e.g. `bindCollaboratorToOpportunity`).
     */
    public static function getId(): string;
}
