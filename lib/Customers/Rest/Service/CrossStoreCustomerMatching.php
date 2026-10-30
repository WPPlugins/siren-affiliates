<?php

namespace Siren\Customers\Rest\Service;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Customers\Service\Services\CrossStoreMatching;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * PUT /customers/matching/cross-store: an org admin confirms, or withdraws,
 * that the org's stores are one business whose privacy notices cover
 * linking a shopper across them. Body: `{"confirmed": true}`. It answers the
 * current setting, so the settings screen can read it from the same route
 * with GET.
 *
 * Admin only. Until an admin confirms, customers are suggested and merged
 * only within one store.
 */
class CrossStoreCustomerMatching implements Controller, HasMiddleware
{
    public function __construct(
        protected Response $response,
        protected CrossStoreMatching $matching,
        protected LoggerStrategy $logger,
        protected SessionAuthMiddleware $sessionAuth,
        protected AdminAuthMiddleware $requiresAdmin
    ) {
    }

    public function getResponse(Request $request): Response
    {
        $confirmed = $request->getParam('confirmed');

        if (!is_bool($confirmed)) {
            return $this->response->setError('Send confirmed as true or false.', 400);
        }

        try {
            if ($confirmed && !$this->matching->isConfirmed()) {
                $this->matching->confirm();
            } elseif (!$confirmed && $this->matching->isConfirmed()) {
                $this->matching->withdraw();
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Siren could not save this setting. Try again in a moment.', 500);
        }

        return $this->response->setJson(['confirmed' => $this->matching->isConfirmed()])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customers/matching/cross-store';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->sessionAuth, $this->requiresAdmin];
    }
}
