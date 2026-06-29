<?php

namespace Siren\Components\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Components\Core\Interfaces\ComponentStorageService;
use Siren\Components\Service\Services\ComponentRegistryService;

final class Initializer implements CanSetContainer, HasClassDefinitions
{
    use HasSettableContainer;
    use CanLoadInitializers;

    public function getClassDefinitions(): array
    {
        return [
            ComponentRegistryService::class => ComponentStorageService::class
        ];
    }
}
