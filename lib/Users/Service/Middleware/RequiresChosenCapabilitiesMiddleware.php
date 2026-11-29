<?php

namespace Siren\Users\Service\Middleware;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Exceptions\CodedAuthorizationException;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Users\Core\Interfaces\HasCapabilities;
use Siren\Users\Core\Interfaces\RequiresCapability;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Denies a request that picks a strategy the session's plan does not include.
 *
 * {@see RequiresCapabilityMiddleware} gates a whole route. This one gates a
 * value inside the request: the route hands it a callable that turns the
 * request into the strategies it chose (for example the structure resolver a
 * collaborator group names), and any chosen strategy that implements
 * {@see RequiresCapability} must be granted. Choices that are null or carry no
 * requirement pass, so a route only blocks the paid choices.
 *
 * Same session rules as the route gate: a user that is not a HasCapabilities
 * (the WordPress single-tenant user) and an unrestricted session (null tokens)
 * are never blocked.
 *
 * @see \Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory::forChoices()
 */
class RequiresChosenCapabilitiesMiddleware implements Middleware
{
    /** @var callable(Request): iterable<object|null> */
    protected $choices;

    /**
     * @param callable(Request): iterable<object|null> $choices Resolves the strategies the request chose.
     */
    public function __construct(
        callable $choices,
        protected CurrentUserResolverStrategy $userResolver,
        protected CapabilityService $capabilities
    ) {
        $this->choices = $choices;
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When a chosen strategy needs a capability
     *                                the authoritative session lacks.
     */
    public function process(Request $request): void
    {
        $user = $this->userResolver->getCurrentUser();

        if (!$user instanceof HasCapabilities) {
            return;
        }

        foreach (($this->choices)($request) as $choice) {
            if (!$choice instanceof RequiresCapability) {
                continue;
            }

            $capability = $choice->getRequiredCapability();

            if (!$this->capabilities->grants($user->getEntitlements(), $capability)) {
                throw new CodedAuthorizationException(
                    'Your plan does not include this feature.',
                    ApiErrorCode::PLAN_REQUIRED, /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    ['capability' => $capability, 'plan' => $this->capabilities->minimumTierFor($capability)], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    403
                );
            }
        }
    }
}
