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
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Customers\Service\Services\CustomerReach;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Core\Support\Rows;
use Throwable;

/**
 * GET /customers/suggestions: open suggestions that two customers may be one
 * person, strongest first, each with both customers. `customerId` keeps
 * those that involve that customer. A member limited to some Properties sees
 * a pair only when they reach both customers.
 *
 * Suggestions across stores exist only after an org admin confirmed that
 * the stores are one business, so this lists none before that.
 */
class ListCustomerSuggestions implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    /** The most suggestions one answer lists. */
    public const LIMIT = 100;

    public function __construct(
        protected Response $response,
        protected CustomerRecordKind $kind,
        protected CustomerPresenter $presenter,
        protected CustomerReach $reach,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $customerId = self::idOrNull($request->getParam('customerId'));
        $conditions = [['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]];

        try {
            $rows = Rows::of($this->kind->getSuggestions()->andWhere($conditions, 500, null, 'strength', 'DESC'), MergeSuggestion::class);
            $items = [];

            foreach ($rows as $row) {
                if ($customerId !== null && !in_array($customerId, [$row->getRecordId(), $row->getOtherRecordId()], true)) {
                    continue;
                }

                $first = $this->kind->getRecords()->find($row->getRecordId());
                $second = $this->kind->getRecords()->find($row->getOtherRecordId());

                if (!$first instanceof Customer || !$second instanceof Customer || !$this->reach->reaches($first->getId()) || !$this->reach->reaches($second->getId())) {
                    continue;
                }

                $items[] = [
                    'id' => $row->getId(),
                    'signal' => $row->getSignal(),
                    'strength' => $row->getStrength(),
                    'customers' => [$this->presenter->present($first), $this->presenter->present($second)],
                ];

                if (count($items) >= self::LIMIT) {
                    break;
                }
            }
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['data' => $items])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customers/suggestions';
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
