<?php

namespace Siren\Validations\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Validations\Core\Interfaces\TokenResultPage;
use Siren\Validations\Service\Listeners\HandleValidation;
use Siren\Validations\Service\Pages\NoTokenResultPage;

final class Initializer implements CanSetContainer, HasListeners, HasClassDefinitions
{
    use HasSettableContainer;

    public function getListeners(): array
    {
        return [
            SiteVisited::class => HandleValidation::class
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            // A platform shows no token page unless it binds one. WordPress
            // does, in its platform overrides.
            NoTokenResultPage::class => TokenResultPage::class,
        ];
    }
}
