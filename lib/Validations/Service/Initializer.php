<?php

namespace Siren\Validations\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Validations\Service\Listeners\HandleValidation;

final class Initializer implements CanSetContainer, HasListeners
{
    use HasSettableContainer;

    public function getListeners(): array
    {
        return [
            SiteVisited::class => HandleValidation::class
        ];
    }
}