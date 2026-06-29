<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Core\Core\Interfaces\HasRequiredArgs;
use Siren\Engagements\Core\Models\EngagementCalculationContext;
use Siren\Engagements\Core\Models\EngagementCalculationResult;

/**
 * Pluggable scoring strategy for an engagement trigger.
 *
 * When a trigger event fires (a sale, a coupon use, etc.) the trigger
 * strategy decides WHICH programs are eligible. The calculation strategy
 * chosen on a program × engagement-type row decides WHO gets engagements
 * and HOW MUCH each gets. The default `Fixed` strategy wraps the
 * historical one-engagement-for-the-trigger-at-a-static-value behavior.
 *
 * Strategies live in the standard 3-tier registry: Plus, Pro, and third
 * parties contribute their own via
 * {@see \Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated}.
 */
interface EngagementCalculationStrategy extends HasRequiredArgs
{
    /**
     * Stable identifier for the strategy, stored in
     * `wp_siren_program_engagement_types.calculationType` and used as
     * the registry key. Lowercase camelCase — e.g. `'fixed'`,
     * `'groupMembership'`.
     */
    public static function getId(): string;

    /**
     * Human-readable name shown in the program-edit calc picker.
     */
    public function getName(): string;

    /**
     * Human-readable explanation shown next to the option label.
     */
    public function getDescription(): string;

    /**
     * Produces the engagements to emit for one program × opportunity.
     * The caller (the trigger service) loops the result and creates one
     * engagement record per entry.
     *
     * Args are loaded from `wp_siren_configs` (keyed by
     * `programEngagementTypeArg` / context's `programEngagementTypeId`)
     * and read inside the strategy — they aren't passed in directly so
     * the interface stays stable as future args grow per-strategy.
     *
     * @return EngagementCalculationResult[]
     */
    public function calculate(EngagementCalculationContext $context): array;
}
