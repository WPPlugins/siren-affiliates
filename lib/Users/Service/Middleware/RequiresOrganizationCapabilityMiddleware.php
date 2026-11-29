<?php

namespace Siren\Users\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Exceptions\CodedAuthorizationException;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Denies a request when the organization's plan lacks a capability, whoever
 * is signed in.
 *
 * {@see RequiresCapabilityMiddleware} reads the plan off the signed-in user's
 * token. That is right for routes only admins and members reach, but a
 * collaborator's token carries an empty list on purpose, so it would refuse a
 * collaborator of a Plus organization too. This gate asks
 * {@see EntitlementTokenProvider} instead, which answers with the
 * organization's plan for every caller. Use it on a route a collaborator
 * reaches for a feature of the organization's plan, such as entering the
 * address their PayPal payouts go to.
 *
 * WordPress answers with the tier of the installed build, so a build that
 * ships the route always passes. An unknown plan (null) passes.
 *
 * @see \Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory::forOrganization()
 */
class RequiresOrganizationCapabilityMiddleware implements Middleware
{
    public function __construct(
        protected string $capability,
        protected EntitlementTokenProvider $plan,
        protected CapabilityService $capabilities
    ) {
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When the organization's plan is known and
     *                                does not include the capability.
     */
    public function process(Request $request): void
    {
        if ($this->capabilities->grants($this->plan->getEntitlements(), $this->capability)) {
            return;
        }

        throw new CodedAuthorizationException(
            'Your plan does not include this feature.',
            ApiErrorCode::PLAN_REQUIRED, /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            ['capability' => $this->capability, 'plan' => $this->capabilities->minimumTierFor($this->capability)], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            403
        );
    }
}
