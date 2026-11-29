<?php

namespace Siren\Configs\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Configs\Core\Interfaces\FeatureFlags;

/**
 * Answers 404 on a route while its feature flag is off for the current org,
 * so flagged work stays out of reach until the flag is on.
 *
 * A route builds it with the flag it sits behind:
 * `new RequiresFeatureFlag($this->flags, FeatureFlag::ONBOARDING_WIZARD)`.
 * Put it after the session middleware, so the org is known.
 */
class RequiresFeatureFlag implements Middleware
{
    public function __construct(
        protected FeatureFlags $flags,
        protected string $flag
    ) {
    }

    /**
     * @throws RestException When the flag is off for the current org.
     */
    public function process(Request $request): void
    {
        if ($this->flags->isOn($this->flag)) {
            return;
        }

        throw new RestException('Not found.', ['type' => 'FEATURE_OFF', 'flag' => $this->flag], 404); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
    }
}
