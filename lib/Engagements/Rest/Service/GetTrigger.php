<?php

namespace Siren\Engagements\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Engagements\Core\Services\TriggerSetupService;
use Siren\Engagements\Service\Providers\EngagementsServiceConfigurationProvider;
use Siren\Programs\Core\Models\Program;

/**
 * GET /engagements/events/{id}
 *
 * One event from {@see GetTriggers}, with how to trigger it on each edition.
 * An event that can't be made to work on any setup answers 404.
 *
 * An org's own event has an id such as `custom:12`. The id may hold a colon,
 * sent as is or encoded as `%3A`, so the route takes both and decodes it.
 */
class GetTrigger implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected EngagementsServiceConfigurationProvider $config,
        protected TriggerSetupService $events,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $event = $this->events->find(rawurldecode((string) $request->getParam('id')));

            if ($event === null) {
                $this->response->setError('No event found with that ID.', 404);
            } else {
                $this->response->setJson($event)->setStatus(200);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong reading this event.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/events/(?P<id>[\w:%-]+)';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class)];
    }
}
