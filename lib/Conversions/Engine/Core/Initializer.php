<?php

namespace Siren\Conversions\Engine\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ConversionPending;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Core\Events\SaleReadyToAward;
use Siren\Conversions\Engine\Core\Listeners\ApproveTransactionConversions;
use Siren\Conversions\Engine\Core\Listeners\BuildConversions;
use Siren\Conversions\Engine\Core\Listeners\CancelConversions;
use Siren\Conversions\Engine\Core\Listeners\DemoteObligationOnConversionPending;
use Siren\Conversions\Engine\Core\Listeners\InitializeLeadConversion;
use Siren\Conversions\Engine\Core\Listeners\InitializeRenewalConversion;
use Siren\Conversions\Engine\Core\Listeners\InitializeSaleConversion;
use Siren\Conversions\Engine\Core\Listeners\MarkObligationsAsApproved;
use Siren\Conversions\Engine\Core\Listeners\RecordSale;
use Siren\Conversions\Engine\Core\Listeners\RenewConversions;

/**
 * The Core half of the Conversions engine: the listeners that start, build,
 * approve, cancel and renew conversions when a sale, lead, renewal or
 * refund comes in.
 */
class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ConversionInitialized::class => BuildConversions::class,
            ConversionRenewed::class => RenewConversions::class,
            ConversionApproved::class => [
                MarkObligationsAsApproved::class
            ],
            ConversionPending::class => [
                DemoteObligationOnConversionPending::class
            ],
            // Every sale is recorded first, then awarded when it can be.
            SaleTriggered::class => [
                RecordSale::class,
            ],
            SaleReadyToAward::class => [
                InitializeSaleConversion::class
            ],
            LeadTriggered::class => [
                InitializeLeadConversion::class
            ],
            RenewalTriggered::class => [
                InitializeRenewalConversion::class
            ],
            TransactionCompleted::class => [
                ApproveTransactionConversions::class,
            ],
            RefundTriggered::class => CancelConversions::class,
        ];
    }
}
