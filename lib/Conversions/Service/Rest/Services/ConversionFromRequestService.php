<?php

namespace Siren\Conversions\Service\Rest\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Conversions\Core\Models\Builder\ConversionBuilder;

class ConversionFromRequestService
{
    /**
     * Extracts and builds conversion attributes from HTTP request parameters.
     *
     * @param Request $request The HTTP request containing conversion data.
     * @return array The conversion attributes array built from the request parameters.
     */
    public function getConversionAttributes(Request $request): array
    {
        return (new ConversionBuilder())
            ->setEngagementId($request->getParam('engagementId'))
            ->setType($request->getParam('type'))
            ->setTransactionId($request->getParam('transactionId'))
            ->setStatus($request->getParam('status'))
            ->setObligationId($request->getParam('obligationId'))
            ->build();
    }
}
