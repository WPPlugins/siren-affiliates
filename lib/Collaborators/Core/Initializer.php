<?php

namespace Siren\Collaborators\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Facades\CollaboratorAliases;
use Siren\Collaborators\Core\Facades\Collaborators;
use Siren\Collaborators\Core\Listeners\RegisterCollaboratorFieldStrategies;
use Siren\Collaborators\Core\Listeners\RegisterCoreCollaboratorResolvers;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

final class Initializer implements HasFacades, HasListeners
{
    public function getFacades(): array
    {
        return [
            Collaborators::instance(),
            CollaboratorAliases::instance(),
        ];
    }

    public function getListeners(): array
    {
        return [
            CollaboratorResolverRegistryInitiated::class => RegisterCoreCollaboratorResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterCollaboratorFieldStrategies::class,
        ];
    }
}
