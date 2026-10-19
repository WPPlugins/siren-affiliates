<?php

namespace Siren\Transactions\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Engine\Core\Listeners\CancelRefundedTransactions;

/**
 * The Transactions engine's Service half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            RefundTriggered::class => CancelRefundedTransactions::class,
        ];
    }
}
