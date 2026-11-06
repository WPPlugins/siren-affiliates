<?php

namespace Siren\Organizations\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Organizations\Core\Exceptions\OutreachRequiresConfirmedEmailException;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * Refuses the routes that reach people or move money while the
 * organization's owner has not confirmed their email address.
 *
 * Modeled on the no-plan session check: one list of routes at the front of
 * the pipeline, after the session resolves the organization. Every other
 * route stays open, because building, importing a recipe, connecting a
 * store, using API keys, running a test sale and validating the site only
 * bring data into Siren.
 *
 * A list of refused routes is open by default for a route added later, so
 * this is the first of two checks. Each sender asks
 * {@see OrganizationOutreachGate} itself before it sends.
 *
 * The answer comes from the organization's confirmation state, never from
 * the edition or platform. Where accounts have no unconfirmed state, the
 * gate always answers yes and this refuses nothing.
 */
class OutreachGateMiddleware implements Middleware
{
    /**
     * Each entry is [HTTP method, path after the REST namespace]. `{slug}`
     * matches one path segment.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    public const GATED = [
        // Adding a team member emails them and gives them the org. A
        // squatter must not plant a second admin before the owner recovers it.
        ['POST', '/auth/members'],
        ['POST', '/auth/invites/{slug}/resend'],
        // Test notifications go to addresses someone typed in.
        ['POST', '/notifications/test'],
        // Replies from collaborators would go to an unproven address.
        ['PUT', '/notifications/reply-to'],
        // Invitations go to addresses someone typed in. The app asks for the
        // code before it lets the merchant send, and this holds without it.
        ['POST', '/collaborators/invitations'],
        ['POST', '/collaborators/{slug}/invitation/resend'],
        // Emails the collaborator whose records are being merged.
        ['POST', '/collaborators/{slug}/merge/resend'],
        // Money leaves.
        ['POST', '/payouts/autofulfill'],
        ['POST', '/payouts/{slug}/retry'],
    ];

    public function __construct(
        protected OrganizationOutreachGate $gate,
        protected HasRestNamespace $namespace,
    ) {
    }

    /**
     * @throws OutreachRequiresConfirmedEmailException When a gated route is asked for while the owner is unconfirmed.
     */
    public function process(Request $request): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        if (!$this->gates($method, $path)) {
            return;
        }

        if ($this->gate->canReachPeople()) {
            return;
        }

        throw new OutreachRequiresConfirmedEmailException();
    }

    /**
     * Whether the route is one that reaches people or moves money.
     */
    public function gates(string $method, string $path): bool
    {
        $prefix = '/' . trim($this->namespace->getRestNamespace(), '/');

        if (!str_starts_with($path, $prefix . '/')) {
            return false;
        }

        $tail = rtrim(substr($path, strlen($prefix)), '/');

        foreach (self::GATED as [$gatedMethod, $pattern]) {
            if ($gatedMethod !== strtoupper($method)) {
                continue;
            }

            $regex = '~^' . str_replace('\{slug\}', '[A-Za-z0-9_-]+', preg_quote($pattern, '~')) . '$~';

            if (preg_match($regex, $tail) === 1) {
                return true;
            }
        }

        return false;
    }
}
