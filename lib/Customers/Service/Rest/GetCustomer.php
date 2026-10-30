<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Service\Services\CustomerDirectory;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Customers\Service\Services\CustomerReach;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Service\Services\MergeSuggestionService;
use Siren\Transactions\Core\Models\Transaction;
use Throwable;

/**
 * GET /customers/{id}: one customer for its page, with its open suggestions
 * and the sales Siren credited from its activity. A merged customer answers
 * with `mergedIntoId`, so the screen can open the kept one.
 */
class GetCustomer implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public function __construct(
        protected Response $response,
        protected CustomerRecordKind $kind,
        protected CustomerDirectory $directory,
        protected CustomerPresenter $presenter,
        protected CustomerReach $reach,
        protected MergeSuggestionService $suggestions,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $id = self::idOrNull($request->getParam('id'));

        try {
            $customer = $id === null ? null : $this->kind->getRecords()->find($id);

            if (!$customer instanceof Customer || !$this->reach->reaches($customer->getId())) {
                return $this->response->setError('That customer doesn\'t exist.', 404);
            }

            $suggestions = [];

            foreach ($this->suggestions->involving($this->kind, [$customer->getId()], MergeSuggestion::STATE_OPEN) as $row) {
                $other = $this->kind->getRecords()->find($this->suggestions->otherOf($row, $customer->getId()));

                if ($other instanceof Customer && !$other->isMerged() && $this->reach->reaches($other->getId())) {
                    $suggestions[] = [
                        'id' => $row->getId(),
                        'signal' => $row->getSignal(),
                        'strength' => $row->getStrength(),
                        'customer' => $this->presenter->present($other),
                    ];
                }
            }

            $sales = array_map(static fn (Transaction $transaction): array => [
                'id' => $transaction->getId(),
                'date' => $transaction->getCreatedDate()->format(DATE_ATOM),
                'status' => $transaction->getStatus(),
            ], $this->directory->salesOf($customer->getId()));

            return $this->response->setJson([
                'customer' => $this->presenter->present($customer),
                'suggestions' => $suggestions,
                'sales' => $sales,
                'crossStoreConfirmed' => $this->kind->crossStoreConfirmed(),
            ])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        // Digits only, so /customers/suggestions is never read as an id.
        return '/customers/(?P<id>\d+)';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Opportunity::class)];
    }
}
