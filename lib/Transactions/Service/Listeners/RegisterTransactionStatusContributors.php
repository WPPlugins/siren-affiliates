<?php

namespace Siren\Transactions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;
use Siren\Transactions\Service\Datastores\TransactionSourceProvider;

/**
 * Contributes the transaction-source registry to the Utilities status report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterTransactionStatusContributors implements CanHandle
{
    public function __construct(
        protected TransactionSourceProvider $transactionSources,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'transaction-sources',
            'Transaction sources',
            fn (): array => $this->transactionSources->getTransactionSources(),
            null,
            'No active e-commerce extension. Install WooCommerce, EDD, LifterLMS, North Commerce, or Gravity Forms to register sources.',
        ));
    }
}
