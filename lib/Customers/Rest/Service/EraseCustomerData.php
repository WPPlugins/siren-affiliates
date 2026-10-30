<?php

namespace Siren\Customers\Rest\Service;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Customers\Core\Exceptions\CustomerDataRequestFailedException;
use Siren\Customers\Core\Interfaces\CustomerDataRequests;
use Siren\Customers\Core\Models\CustomerDataAccess;
use Siren\Customers\Rest\Service\Traits\ReadsCustomerDataRequest;

/**
 * POST /customer-data/erase: erases what Siren holds about one shopper, when
 * the shopper asks the merchant to.
 *
 * The body names the shopper as {@see ExportCustomerData} does. It removes
 * the store identifiers that lead to the shopper, their links to
 * collaborators and the order claims, clears them from coupon uses, held
 * orders and paused events, and retires their opportunities so a returning
 * browser is never linked back. Sales and commissions stay for the
 * merchant's accounting, without those links.
 *
 * Answers 200 with `found`, `removed`, `retained`, `messages`,
 * `unlinkedCollaborators` (a count) and `complete`. A request that didn't
 * complete can be sent again. Erasing twice changes nothing.
 *
 * Needs the Delete grant on {@see CustomerDataAccess}, which only org admins
 * and connected sites hold.
 */
class EraseCustomerData implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ReadsCustomerDataRequest;

    public function __construct(
        protected Response $response,
        protected CustomerDataRequests $requests,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            [$references, $opportunityIds, $email] = $this->named($request);
        } catch (InvalidArgumentException $e) {
            return $this->response->setError($e->getMessage(), 400);
        }

        try {
            $report = $this->requests->erase($references, $opportunityIds, $email);
        } catch (CustomerDataRequestFailedException $e) {
            return $this->response->setError($e->getMessage(), 503);
        }

        return $this->response->setJson($report->toArray())->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customer-data/erase';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, CustomerDataAccess::class),
        ];
    }
}
