<?php

namespace Siren\WordPress\Core\Middlewares;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthenticationException;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Events\Core\Interfaces\EventIngestionAuthMiddleware;
use Siren\Transactions\Core\Models\Transaction;
use Siren\WordPress\Core\Providers\DispatchedRestRouteProvider;

/**
 * Guards POST /wp-json/siren/v1/event/{slug} on WordPress.
 *
 * The route takes events from a merchant's own server, so every event needs
 * credentials, built-in or custom, `site-visited` included. A sale creates
 * commissions and a refund reverses them, and the others feed the same
 * engine. The caller must be signed in to WordPress and hold the grant
 * POST /siren/v1/transactions asks for, create on {@see Transaction}.
 * WordPress gives that grant to administrators, Siren Platform Managers and
 * Siren Program Managers (see `SetUserPermissions`), and never to payout
 * managers, viewers or collaborators. Siren Cloud asks the same of a
 * dashboard session ({@see \Siren\SaaS\Auth\ApiKeyAuthMiddleware}). Headless
 * frontends send an application password over HTTP Basic auth from their
 * server.
 *
 * A browser records a referred visit on POST /wp-json/siren/v1/track/visit,
 * which takes no credentials and records nothing else
 * ({@see \Siren\Events\Service\Rest\TrackVisit}).
 *
 * The slug comes from the URL parameters of the route WordPress dispatched
 * ({@see DispatchedRestRouteProvider}), never from a body or query
 * parameter. WordPress merges a body `eventSlug` over the route's, so this
 * middleware writes the route's slug back onto the request before anything
 * else reads it.
 *
 * The 401 and 403 thrown here matter. PHPNomad's WordPress RestStrategy runs
 * this middleware from the route's permission callback and turns those two
 * codes into a WP_Error, so WordPress refuses the request before any event
 * is built.
 *
 * SaaS binds {@see \Siren\SaaS\Auth\ApiKeyAuthMiddleware} instead.
 *
 * @see \Siren\Events\Service\Rest\IngestEvent
 * @see \Siren\WordPress\Integration\Listeners\SetUserPermissions
 */
class WordPressIngestionAuthMiddleware implements EventIngestionAuthMiddleware
{
    protected DispatchedRestRouteProvider $route;

    public function __construct(DispatchedRestRouteProvider $route)
    {
        $this->route = $route;
    }

    /**
     * @inheritDoc
     * @throws AuthenticationException When no WordPress user is signed in.
     * @throws AuthorizationException When the user may not record transactions.
     */
    public function process(Request $request): void
    {
        $slug = $this->route->getUrlParam('eventSlug');

        if ($slug !== null) {
            $request->setParam('eventSlug', $slug);
        }

        $user = $request->getUser();

        if ($user && $this->mayRecordTransactions($user)) {
            return;
        }

        if (!$user) {
            throw new AuthenticationException(
                'Sign in to send events. Headless sites send a WordPress application password from their server. Browsers record referred visits on /track/visit.',
                [],
                401
            );
        }

        throw new AuthorizationException(
            "You don't have permission to send events.",
            [],
            403
        );
    }

    protected function mayRecordTransactions(User $user): bool
    {
        return $user->canDoAction(new Action(ActionTypes::Create, Transaction::class));
    }
}
