<?php

namespace Siren\Transactions\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Abstracts\RemoveDeletedMappingsEvent;

class RemoveDeletedTransactionMappings extends RemoveDeletedMappingsEvent
{
    protected function getLocalType(): string
    {
        return 'transaction';
    }
}