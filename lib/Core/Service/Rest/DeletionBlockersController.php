<?php

namespace Siren\Core\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;

/**
 * Says what is still attached to a record before anybody deletes it.
 *
 * Endpoint: GET /{base}/{id}/deletion-blockers
 *
 * A delete dialog calls this so it can tell the person what the record still
 * has attached. It runs the same check the permanent delete runs, so what the
 * dialog shows and what the delete refuses can never disagree.
 *
 * Response format:
 * {
 *   "canDeletePermanently": false,
 *   "blockers": [{"key": "unpaidPayouts", "count": 2, "label": "2 unpaid payouts"}],
 *   "summary": "2 unpaid payouts and 1 obligation that has not been paid out"
 * }
 *
 * Each record type has its own small subclass that names the route, the
 * datastore and the model.
 */
abstract class DeletionBlockersController implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected DeletionGuardService $deletionGuard;
    protected OwnerAccessMiddlewareFactory $ownerAccess;
    protected CurrentContextResolverStrategy $currentContextResolver;

    public function __construct(
        Response $response,
        DeletionGuardService $deletionGuard,
        OwnerAccessMiddlewareFactory $ownerAccess,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy
    ) {
        $this->response = $response;
        $this->deletionGuard = $deletionGuard;
        $this->ownerAccess = $ownerAccess;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /**
     * The route base of the record type, for example `/collaborators`.
     */
    abstract protected function getEndpointBase(): string;

    /**
     * The datastore that holds the record, used to answer 404 for a wrong id.
     */
    abstract protected function getDatastore(): Datastore;

    /**
     * The model class the deletion guard is asked about.
     *
     * @return class-string
     */
    abstract protected function getRecordType(): string;

    /**
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        $blockers = $this->deletionGuard->getBlockers($this->getRecordType(), (int) $request->getParam('id'));

        $this->response->setJson([
            'canDeletePermanently' => $blockers === [],
            'blockers' => array_map(fn(DeletionBlocker $blocker) => $blocker->toArray(), $blockers),
            'summary' => $blockers === []
                ? ''
                : $this->deletionGuard->joinPhrases(array_map(fn(DeletionBlocker $blocker) => $blocker->describe(), $blockers)),
        ])->setStatus(200);

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->getEndpointBase() . '/{id}/deletion-blockers';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            // Whoever may delete the record may ask what stands in the way.
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, $this->getRecordType()),
            // A collaborator's own session never deletes records.
            $this->ownerAccess->orgWideOnly(),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->getDatastore(), 'id'),
        ];
    }

    /**
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
