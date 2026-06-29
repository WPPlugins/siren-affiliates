<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * Saves transaction compilers when a program is created or updated via REST API.
 *
 * Transaction compilers determine which parts of a transaction are included
 * when calculating commissions (line items, discounts, fees, shipping, taxes).
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveTransactionCompilers implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected ProgramTransactionCompilerDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(ProgramTransactionCompilerDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    /**
     * Handle saving transaction compilers for a program.
     *
     * @param ProgramActionEvent $event
     * @return void
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $transactionCompilers = $event->getRequest()->getParam('transactionCompilers');

        // transactionCompilers is optional - if not provided, skip
        if ($transactionCompilers === null) {
            return;
        }

        // Ensure it's an array
        if (!is_array($transactionCompilers)) {
            return;
        }

        $programId = $event->getProgramId();

        try {
            // Delete existing compilers for this program
            $this->datastore->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId]
            ]);

            // Create new compilers
            foreach ($transactionCompilers as $compiler) {
                // Skip invalid values
                if (!is_string($compiler) || empty($compiler)) {
                    continue;
                }

                $this->datastore->create([
                    'programId' => $programId,
                    'transactionCompiler' => $compiler,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving transaction compilers");
        }
    }
}
