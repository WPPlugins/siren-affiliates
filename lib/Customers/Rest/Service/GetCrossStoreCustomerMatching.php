<?php

namespace Siren\Customers\Rest\Service;

use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * GET /customers/matching/cross-store: whether an org admin confirmed that
 * the org's stores are one business. See {@see CrossStoreCustomerMatching}.
 */
class GetCrossStoreCustomerMatching extends CrossStoreCustomerMatching
{
    public function getResponse(Request $request): Response
    {
        return $this->response->setJson(['confirmed' => $this->matching->isConfirmed()])->setStatus(200);
    }

    public function getMethod(): string
    {
        return Method::Get;
    }
}
