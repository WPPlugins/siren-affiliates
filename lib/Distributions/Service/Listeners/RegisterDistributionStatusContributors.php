<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider;
use Siren\Distributions\Core\Services\TransactionCompilerService;
use Siren\Distributions\Service\Services\DistributionIncentiveResolverRegistryService;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;

/**
 * Contributes Distribution registries (incentive resolvers, transaction
 * compilers, post-allocation actions) to the Utilities status report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterDistributionStatusContributors implements CanHandle
{
    public function __construct(
        protected DistributionIncentiveResolverRegistryService $distributionIncentiveResolvers,
        protected TransactionCompilerService $transactionCompilers,
        protected PostAllocationActionStrategyProvider $postAllocationActions,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'distribution-incentive-resolvers',
            'Distribution incentive resolvers',
            fn (): array => $this->distributionIncentiveResolvers->getAll(),
        ));

        $event->addContributor(new RegistryStatusContributor(
            'transaction-compilers',
            'Transaction compilers',
            fn (): array => $this->transactionCompilers->getAll(),
        ));

        $event->addContributor(new RegistryStatusContributor(
            'post-allocation-actions',
            'Post-allocation actions',
            fn (): array => $this->postAllocationActions->getAll(),
        ));
    }
}
