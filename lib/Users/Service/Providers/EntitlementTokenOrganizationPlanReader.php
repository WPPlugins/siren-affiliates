<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Exceptions\PlanUnreadableException;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\OrganizationPlanReader;

/**
 * The default org plan: the answer {@see EntitlementTokenProvider} gives.
 *
 * Right wherever the plan belongs to the build or the site rather than to a
 * session: WordPress, where it is the build tier, and a connected store. Siren
 * Cloud binds {@see \Siren\SaaS\Auth\CloudOrganizationPlanReader} over it.
 *
 * Bound in {@see \Siren\Users\Service\Initializer}.
 */
class EntitlementTokenOrganizationPlanReader implements OrganizationPlanReader
{
    public function __construct(protected EntitlementTokenProvider $tokens)
    {
    }

    /**
     * @inheritDoc
     * @throws PlanUnreadableException Wrapping whatever the provider threw.
     */
    public function currentPlan(): ?array
    {
        try {
            return $this->tokens->getEntitlements();
        } catch (\Throwable $e) {
            throw new PlanUnreadableException(\esc_html($e->getMessage()), 0, $e);
        }
    }
}
