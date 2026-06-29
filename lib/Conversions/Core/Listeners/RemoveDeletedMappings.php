<?php

namespace Siren\Conversions\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Abstracts\RemoveDeletedMappingsEvent;

class RemoveDeletedMappings extends RemoveDeletedMappingsEvent
{
    protected function getLocalType(): string
    {
        return 'conversion';
    }
}