<?php

namespace Siren\Fulfillments\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Fulfillments\Rest\Service\DeleteFulfillment;
use Siren\Fulfillments\Rest\Service\ExportPayouts;
use Siren\Fulfillments\Rest\Service\FulfillmentBulkAction;
use Siren\Fulfillments\Rest\Service\GenerateFulfillments;
use Siren\Fulfillments\Rest\Service\GetFulfillmentById;
use Siren\Fulfillments\Rest\Service\GetFulfillments;
use Siren\Fulfillments\Rest\Service\GetPayoutById;
use Siren\Fulfillments\Rest\Service\GetPayouts;
use Siren\Fulfillments\Rest\Service\PayoutBulkAction;
use Siren\Fulfillments\Rest\Service\UpdateFulfillment;

/**
 * The Fulfillments REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            // Fulfillment endpoints
            GetFulfillments::class,
            GetFulfillmentById::class,
            UpdateFulfillment::class,
            DeleteFulfillment::class,
            FulfillmentBulkAction::class,
            GenerateFulfillments::class,
            // Payout endpoints
            GetPayouts::class,
            GetPayoutById::class,
            PayoutBulkAction::class,
            ExportPayouts::class,
        ];
    }
}
