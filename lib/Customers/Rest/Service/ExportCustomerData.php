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
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Rest\Service\Traits\ReadsCustomerDataRequest;

/**
 * POST /customer-data/export: what Siren holds about one shopper, for the
 * merchant to pass on when the shopper asks for a copy.
 *
 * The body names the shopper by `email`, which Cloud hashes under the org's
 * key before it looks anything up and never keeps, by `references`, each a `{type, id}` identifier
 * as Siren keeps it, such as `{"type": "stripe_customer@property:5", "id":
 * "cus_123"}`, and by `opportunityIds`. A connected site names its own
 * WordPress users as `wordpress_user`, and Cloud keeps them to the site's
 * store. Answers 200 with `items`, which is empty when Siren holds nothing.
 *
 * Needs the Read grant on {@see CustomerDataAccess}, which only org admins
 * and connected sites hold. The response never names a collaborator.
 */
class ExportCustomerData implements Controller, HasMiddleware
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
            $items = $this->requests->export($references, $opportunityIds, $email);
        } catch (CustomerDataRequestFailedException $e) {
            return $this->response->setError($e->getMessage(), 503);
        }

        return $this->response->setJson([
            'items' => array_map(static fn(CustomerDataItem $item): array => $item->toArray(), $items),
        ])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customer-data/export';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, CustomerDataAccess::class),
        ];
    }
}
