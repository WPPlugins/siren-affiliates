<?php

namespace Siren\Customers\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Database\Service\Contributors\CustomerRecordsStatusContributor;
use Siren\Utilities\Core\Events\StatusReportRequested;

/**
 * Adds the customer records check to the Tools page's status report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterCustomerRecordsStatus implements CanHandle
{
    public function __construct(protected CustomerRecordsStatusContributor $contributor)
    {
    }

    /**
     * @param StatusReportRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addContributor($this->contributor);
    }
}
