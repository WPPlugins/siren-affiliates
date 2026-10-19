<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Conversions\Engine\Core\Services\TransactionConversionAutoApprover;

/**
 * Approves a completed transaction's conversions for programs that have
 * `autoApprove` turned on.
 *
 * @extends CanHandle<TransactionCompleted>
 * @see TransactionConversionAutoApprover
 */
class ApproveTransactionConversions implements CanHandle
{
    protected TransactionConversionAutoApprover $autoApprover;

    public function __construct(TransactionConversionAutoApprover $autoApprover)
    {
        $this->autoApprover = $autoApprover;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if ($event instanceof TransactionCompleted) {
            $this->autoApprover->approveFor($event->getTransaction());
        }
    }
}
