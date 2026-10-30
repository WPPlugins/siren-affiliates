<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Http\Enums\Method;

/**
 * DELETE /customers/{id}/collaborators/{collaboratorId}: unlinks a customer
 * from a collaborator, and every one of the customer's opportunities with
 * it. See {@see LinkCustomerToCollaborator}.
 */
class UnlinkCustomerFromCollaborator extends LinkCustomerToCollaborator
{
    protected function isLinking(): bool
    {
        return false;
    }

    public function getEndpoint(): string
    {
        return '/customers/{id}/collaborators/{collaboratorId}';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }
}
