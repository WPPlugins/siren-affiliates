<?php

namespace Siren\Programs\Core\SaleRules;

use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Programs\Core\Interfaces\JudgesEveryConversion;
use Siren\Programs\Core\Interfaces\SaleBuyer;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Traits\WithCascadeCredits;
use Siren\Users\Core\Interfaces\PlanGate;

/**
 * The first sale rule, on by default: a collaborator earns nothing on an
 * order they placed themself, or on a lead or custom event they sent
 * themself (docs/architecture/enrollers-own-purchases.md, sections 1 and 2).
 * It judges every conversion a program credits, which the sign-in rule
 * blocked before it narrowed to staff.
 *
 * Programs and distributors that existed before the rule have no saved
 * value, so they read as on, which is how the sign-in rule already behaved.
 *
 * Where a calculation that credits other collaborators is bound, such as
 * Pro's upline cascade, and the plan lets a program pick it, the sentence
 * says the member's uplines still earn. The rule judges each collaborator
 * alone, so a cascade's credit to someone else stands.
 */
class LeaveOutOwnPurchases implements SaleRule, JudgesEveryConversion
{
    use WithCascadeCredits;

    public const ID = 'excludeOwnPurchases';

    public function __construct(
        protected ?EngagementCalculationStrategyProviderService $calculations = null,
        protected ?PlanGate $plan = null
    ) {
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function getLabel(): string
    {
        return "Leave out a collaborator's own purchases";
    }

    public function getDescription(): string
    {
        $description = 'When this is on, a collaborator earns nothing here on an order they placed or a lead or event they sent themselves, matched by their store account or their email. Turn it off for a points or loyalty program that rewards customers for what they buy.';

        return $this->creditsOthers() ? $description . " A member's uplines still earn on an order the member placed." : $description;
    }

    public function isOnByDefault(): bool
    {
        return true;
    }

    public function leavesOut(SaleBuyer $buyer, int $collaboratorId): bool
    {
        return $buyer->is($collaboratorId);
    }
}
