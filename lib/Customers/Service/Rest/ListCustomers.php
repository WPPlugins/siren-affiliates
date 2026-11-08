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
use Siren\Customers\Service\Services\CustomerDirectory;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Opportunities\Core\Models\Opportunity;
use Throwable;

/**
 * GET /customers: the merchant's customers, most recently seen first, a page
 * at a time.
 *
 * - `search` finds a customer by its Siren id, a store id or an exact email.
 * - `propertyId` and `integration` keep customers with an identity there.
 * - `linked` is `1` for linked customers and `0` for the rest.
 * - `collaboratorId` keeps one collaborator's customers.
 * - `transactionId` keeps one sale's customer: the one the store named on it, or the one holding its opportunity.
 * - `matches=1` keeps customers with an open suggestion.
 *
 * Only merchants read it. A member limited to some Properties sees a customer
 * only when every identity of it is at a store they reach.
 */
class ListCustomers implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        protected Response $response,
        protected CustomerDirectory $directory,
        protected CustomerPresenter $presenter,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $page = max(1, self::idOrNull($request->getParam('page')) ?? 1);
        $perPage = min(self::MAX_PER_PAGE, self::idOrNull($request->getParam('perPage')) ?? 25);
        $linked = $request->getParam('linked');
        $integration = $request->getParam('integration');
        $propertyId = $request->getParam('propertyId');

        $filters = [
            'search' => is_string($request->getParam('search')) ? (string) $request->getParam('search') : '',
            'propertyId' => is_numeric($propertyId) ? (int) $propertyId : null,
            'integration' => is_string($integration) && $integration !== '' ? strtolower($integration) : null,
            'linked' => $linked === '1' || $linked === 1 || $linked === true ? true : ($linked === '0' || $linked === 0 || $linked === false ? false : null),
            'collaboratorId' => self::idOrNull($request->getParam('collaboratorId')),
            'transactionId' => self::idOrNull($request->getParam('transactionId')),
            'matches' => in_array($request->getParam('matches'), ['1', 1, true], true),
        ];

        try {
            $result = $this->directory->list($filters, $page, max(1, $perPage));
            $customers = [];

            foreach ($result['customers'] as $customer) {
                $customers[] = $this->presenter->present($customer);
            }
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['customers' => $customers, 'total' => $result['total']])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customers';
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
