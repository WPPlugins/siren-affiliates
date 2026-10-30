<?php

namespace Siren\Collaborators\Rest\Service\Aliases;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorCodeHeld;
use Siren\Collaborators\Core\Models\Adapters\AliasAdapter;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Service\Services\CouponAliasUsage;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Validations\Core\IsText;

/**
 * POST /collaborator-aliases: gives a collaborator a code.
 *
 * Body: `code`, `type` (tracking, coupon, or credit_coupon_{CURRENCY}) and
 * `collaboratorId`. A code has one holder per type, counting every
 * namespace of that type (`coupon` and `coupon@property:5` alike), so a code
 * already held answers 409 with the code `code_held`. To move a code to someone else, delete it first, as the
 * coupon panels on a WordPress site do.
 *
 * Answers 201 with the alias.
 */
class CreateCollaboratorAlias implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorDatastore $collaborators,
        protected AliasAdapter $adapter,
        protected ReferencedRecordsMiddlewareFactory $references,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?EventStrategy $events = null,
        protected ?CouponAliasUsage $couponUsage = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $code = trim((string) $request->getParam('code'));
        $type = trim((string) $request->getParam('type'));
        $this->couponUsage?->note($request, $this->response, $type, 'create');

        try {
            // The datastore refuses a code held under this type in any
            // namespace, under a lock, since checkout and tracking find a
            // code by its plain type in all of them.
            $alias = $this->aliases->create([
                'code' => $code,
                'type' => $type,
                'collaboratorId' => (int) $request->getParam('collaboratorId'),
            ]);
        } catch (DuplicateEntryException $e) {
            return ApiErrorCode::respond($this->response, 'That code is already held for this type.', 409, ApiErrorCode::CODE_HELD);
        } catch (DatastoreErrorException $e) {
            if (stripos($e->getMessage(), 'duplicate') !== false) {
                return ApiErrorCode::respond($this->response, 'That code is already held for this type.', 409, ApiErrorCode::CODE_HELD);
            }

            return $this->response->setError('Something went wrong while saving the code.', 500);
        }

        if (!$alias instanceof Alias) {
            return $this->response->setError('Something went wrong while saving the code.', 500);
        }

        // The code is held. Siren Cloud writes it to the activity of the
        // collaborator and the Property it belongs to.
        $this->events?->broadcast(new CollaboratorCodeHeld($alias->getCode(), $alias->getType(), $alias->getCollaboratorId()));

        return $this->response->setJson($this->adapter->toArray($alias))->setStatus(201);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-aliases';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Alias::class),
            new ValidationMiddleware($this),
            // The collaborator must exist in the caller's organization.
            $this->references->forSubject(Alias::class, ['collaboratorId' => $this->collaborators], ['collaboratorId']),
        ];
    }

    public function getValidations(): array
    {
        return [
            'code' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Alias::CODE_LENGTH, 1, true)),
            'type' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(100, 1)),
        ];
    }
}
