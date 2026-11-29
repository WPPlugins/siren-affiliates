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
use Siren\Core\Support\SentParam;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Throwable;

/**
 * POST /customers/merge: merges customers into the one the merchant keeps.
 * "Merge with…" on one row and the bulk "Merge" on selected rows both call
 * it. Opportunities are never merged. They move to the kept customer, each
 * still its own.
 *
 * Body: `{"survivorId": 1, "customerIds": [2, 3], "collaboratorIds": [12]}`.
 * When the customers are linked to different collaborators,
 * `collaboratorIds` says which links the kept customer keeps. Without it the
 * route answers 409 with the question and its choices, and nothing is
 * merged, even in bulk. With `"preview": true` it only answers the questions
 * a merge would ask.
 *
 * It uses the opportunity grant, which is what editing a lifetime link
 * needs today.
 */
class MergeCustomers implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public function __construct(
        protected Response $response,
        protected StoreRecordMergeService $merges,
        protected CustomerRecordKind $kind,
        protected CustomerPresenter $presenter,
        protected LoggerStrategy $logger,
        protected CurrentUserResolverStrategy $users,
        protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $survivorId = self::idOrNull($request->getParam('survivorId'));
        $ids = self::idsOrNull($request->getParam('customerIds'));

        if ($survivorId === null || $ids === null) {
            return $this->response->setError('Send the customer to keep as survivorId, and the customers to merge into it as customerIds.', 400);
        }

        try {
            if ($request->getParam('preview') === true || $request->getParam('preview') === 'true') {
                $conflicts = $this->merges->preview($this->kind, $survivorId, $ids);

                return $this->response->setJson(['conflicts' => array_map(static fn ($conflict) => $conflict->toArray(), $conflicts)])->setStatus(200);
            }

            $answers = [];

            if (SentParam::in($request, 'collaboratorIds')) {
                $kept = self::idsOrNull($request->getParam('collaboratorIds'));

                if ($kept === null) {
                    return $this->response->setError('collaboratorIds must list the collaborators the kept customer stays linked to.', 400);
                }

                $answers[CustomerRecordKind::CONFLICT_COLLABORATORS] = $kept;
            }

            $actor = $this->users->getCurrentUser()?->getId();
            $result = $this->merges->merge($this->kind, $survivorId, $ids, new MergeAnswers($answers), is_numeric($actor) ? (int) $actor : null);

            /** @var Customer $survivor */
            $survivor = $result->survivor;

            return $this->response->setJson(['customer' => $this->presenter->present($survivor), 'mergedIds' => $result->mergedIds()])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/customers/merge';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            // A null list is sent too, so it passes the gate and is then refused.
            ...(SentParam::in($request, 'collaboratorIds')
                ? [$this->capabilityMiddleware->forOrganization(Capabilities::CustomerLinking)]
                : []),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Opportunity::class),
        ];
    }
}
