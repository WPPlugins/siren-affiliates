<?php

namespace Siren\Collaborators\Rest\Service\Aliases;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorCodeFreed;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Service\Services\CouponAliasUsage;
use Siren\Validations\Core\IsText;

/**
 * DELETE /collaborator-aliases?code=...&type=...: frees a code.
 *
 * Both parameters are required, so one call frees exactly one code of one
 * type and never a whole type. A coupon panel calls this when a coupon is
 * renamed, reassigned or deleted. Freeing a code nobody holds is not an
 * error.
 *
 * Answers 200 with `{"deleted": true}`.
 */
class DeleteCollaboratorAliases implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected CollaboratorAliasesDatastore $aliases,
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
        $this->couponUsage?->note($request, $this->response, $type, 'delete');
        $conditions = [
            ['column' => 'code', 'operator' => '=', 'value' => $code],
            ['column' => 'type', 'operator' => '=', 'value' => $type],
        ];

        try {
            // Who held it, read only when someone listens for the change.
            $holders = $this->events === null ? [] : $this->holders($conditions);

            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->aliases->deleteWhere($conditions);
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Something went wrong while freeing the code.', 500);
        }

        // The code is freed. Siren Cloud writes it to the activity of each
        // collaborator who held it and of the Property it belonged to.
        if ($this->events !== null && $holders !== []) {
            $this->events->broadcast(new CollaboratorCodeFreed($code, $type, $holders));
        }

        return $this->response->setJson(['deleted' => true])->setStatus(200);
    }

    /**
     * The collaborators who hold a code under one type.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function holders(array $conditions): array
    {
        $ids = [];

        /** @var array<int, mixed> $found */
        $found = $this->aliases->andWhere($conditions);

        foreach ($found as $alias) {
            if ($alias instanceof Alias) {
                $ids[$alias->getCollaboratorId()] = $alias->getCollaboratorId();
            }
        }

        return array_values($ids);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-aliases';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Alias::class),
            new ValidationMiddleware($this),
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
