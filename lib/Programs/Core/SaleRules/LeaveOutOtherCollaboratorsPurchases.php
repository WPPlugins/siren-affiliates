<?php

namespace Siren\Programs\Core\SaleRules;

use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Programs\Core\Interfaces\SaleBuyer;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Traits\WithCascadeCredits;
use Siren\Users\Core\Interfaces\PlanGate;

/**
 * The second sale rule, off by default: nobody earns on an order another
 * collaborator placed (docs/architecture/enrollers-own-purchases.md,
 * section 3). A store that does not want two affiliates referring each
 * other turns it on.
 *
 * It never decides for the buyer, whom the first rule judges. It matches the
 * buyer by store account only: their own WordPress user, a connected site's
 * user or a folded buyer record's mark, and its sentence says so.
 *
 * A cascade credits each upline through an engagement of their own, so on
 * Pro, where the upline cascade is bound and the plan allows it, the rule
 * leaves out the buyer's uplines too, and its sentence says that.
 */
class LeaveOutOtherCollaboratorsPurchases implements SaleRule
{
    use WithCascadeCredits;

    public const ID = 'excludeOtherCollaboratorsPurchases';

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
        return 'Leave out purchases by other collaborators';
    }

    public function getDescription(): string
    {
        $description = "When this is on, nobody earns here on an order another collaborator placed, matched by that collaborator's store account. Turn it on if you don't want affiliates earning from each other's purchases.";

        return $this->creditsOthers() ? $description . " This includes the buyer's uplines." : $description;
    }

    public function isOnByDefault(): bool
    {
        return false;
    }

    public function leavesOut(SaleBuyer $buyer, int $collaboratorId): bool
    {
        return !$buyer->is($collaboratorId) && $buyer->isACollaborator();
    }
}
