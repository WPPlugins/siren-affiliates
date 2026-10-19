<?php

namespace Siren\Transactions\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Transactions\Rest\Service\CreateTransaction;
use Siren\Transactions\Rest\Service\CreditCollaborator;
use Siren\Transactions\Rest\Service\GetTransactionById;
use Siren\Transactions\Rest\Service\GetTransactionSources;
use Siren\Transactions\Rest\Service\GetTransactions;
use Siren\Transactions\Rest\Service\TransactionBulkAction;

/**
 * The Transactions REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            // Static-path routes first so they take precedence over the
            // generic /{id} pattern (which matches any word-chars — "sources"
            // would otherwise be interpreted as an id and 404 on lookup).
            GetTransactions::class,
            GetTransactionSources::class,
            GetTransactionById::class,
            CreateTransaction::class,
            TransactionBulkAction::class,
            CreditCollaborator::class,
        ];
    }
}
