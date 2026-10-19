<?php

namespace Siren\Obligations\Rest\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Obligations\Core\Models\Builder\ObligationBuilder;

class ObligationFromRequestService
{
    /**
     * Extracts and builds obligation attributes from HTTP request parameters.
     *
     * @param Request $request The HTTP request containing obligation data.
     * @return array The obligation attributes array built from the request parameters.
     */
    public function getObligationAttributes(Request $request): array
    {
        return (new ObligationBuilder())
            ->setCollaboratorId($request->getParam('collaboratorId'))
            ->setStatus($request->getParam('status'))
            ->setAwardType($request->getParam('awardType'))
            ->setValue($request->getParam('value'))
            ->setPayoutId($request->getParam('payoutId'))
            ->build();
    }
}
