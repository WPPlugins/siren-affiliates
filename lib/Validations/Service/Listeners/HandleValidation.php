<?php

namespace Siren\Validations\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Exceptions\InvalidSignatureException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\TokenExpiredException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Exceptions\UnitOfWorkFailedException;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Validations\Core\Events\TokenActionSubmitted;
use Siren\Validations\Core\Interfaces\TokenResultPage;

/**
 * Acts on an action token carried by a site visit, and shows its result.
 *
 * Decoding the token and announcing its action is shared work. Showing the
 * result is the platform's, through {@see TokenResultPage}. On a platform
 * that has no such page the token is left alone: nothing is decoded and
 * nothing is announced.
 *
 * The action is announced inside {@see UnitOfWork::run()}, as a route
 * marked `RunsInUnitOfWork` runs, so work held for the commit runs once
 * every listener of the action is done. A confirmation link on a form that
 * approves on signup raises "Applied" and then approves the person in the
 * same visit, and an enroller on "Applied" reads the person after the
 * approval, as on Siren Cloud, whose confirmation page is such a route.
 * A unit that fails answers 500, as a listener's failure does.
 *
 * @extends CanHandle<SiteVisited>
 */
class HandleValidation implements CanHandle
{
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected JwtService $jwt;
    protected TokenResultPage $page;
    protected HttpRequestContext $request;
    protected UnitOfWork $unitOfWork;

    public function __construct(
        EventStrategy       $event,
        LoggerStrategy      $loggerStrategy,
        JwtService          $jwt,
        TokenResultPage     $page,
        HttpRequestContext  $request,
        UnitOfWork          $unitOfWork
    )
    {
        $this->unitOfWork = $unitOfWork;
        $this->jwt = $jwt;
        $this->logger = $loggerStrategy;
        $this->event = $event;
        $this->page = $page;
        $this->request = $request;
    }

    public function handle(Event $event): void
    {
        $token = $this->request->getParam('siren-token');

        if (!$token || !$this->page->canRespond()) {
            return;
        }

        $props = $this->resolveProps($token);

        $this->page->respond($props['status'], $props['payload'] ?? []);
    }

    /**
     * Decode the token, broadcast the resulting action, and resolve the
     * response props.
     *
     * Defaults to status 400 so an InvalidSignatureException (which logs
     * but sets no status) still produces a well-formed error response.
     *
     * @return array{status: int, payload?: array<string, mixed>}
     */
    public function resolveProps(string $token): array
    {
        $props = ['status' => 400];

        try {
            $props['payload'] = $this->jwt->decodeJwt($token);

            $event = new TokenActionSubmitted($props['payload'], 200);

            try {
                $this->unitOfWork->run(function () use ($event): TokenActionSubmitted {
                    $this->event->broadcast($event);

                    return $event;
                }, static fn(TokenActionSubmitted $done): bool => $done->getStatus() < 400);
                $props['status'] = $event->getStatus();
            } catch (UnitOfWorkFailedException $e) {
                $this->logger->error('A token action could not be saved.', ['exception' => $e]);
                $props['status'] = 500;
            }
        } catch (InvalidSignatureException $e) {
            $this->logger->warning('Someone tried to use an invalid token');
        } catch (TokenExpiredException $e) {
            $props['status'] = 400;
        } catch (JwtException $e) {
            $this->logger->logException($e);
            $props['status'] = 500;
        }

        return $props;
    }
}