<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;
use Throwable;

/**
 * POST /customers/{id}/identities/{identityId}/split: "Split off" one
 * identity into a customer of its own, with the opportunities and sales that
 * came through it and no collaborator linked. It's how a merge is undone,
 * one identity at a time.
 */
class SplitCustomerIdentity implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public function __construct(
        protected Response $response,
        protected StoreRecordMergeService $merges,
        protected CustomerRecordKind $kind,
        protected CustomerIdentityDatastore $identities,
        protected CustomerPresenter $presenter,
        protected LoggerStrategy $logger,
        protected CurrentUserResolverStrategy $users,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $customerId = self::idOrNull($request->getParam('id'));
        $identityId = self::idOrNull($request->getParam('identityId'));

        try {
            if ($customerId === null || $identityId === null) {
                return $this->response->setError('That customer doesn\'t exist.', 404);
            }

            $identity = $this->identities->find($identityId);

            if (!$identity instanceof CustomerIdentity || $identity->getCustomerId() !== $customerId) {
                return $this->response->setError('That identity isn\'t part of this customer.', 404);
            }

            $actor = $this->users->getCurrentUser()?->getId();
            $result = $this->merges->split($this->kind, $identityId, is_numeric($actor) ? (int) $actor : null);

            /** @var Customer $from */
            $from = $this->kind->getRecords()->find($result->from->getId());
            /** @var Customer $into */
            $into = $result->into;

            return $this->response->setJson(['customer' => $this->presenter->present($from), 'split' => $this->presenter->present($into)])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/customers/{id}/identities/{identityId}/split';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Opportunity::class)];
    }
}
