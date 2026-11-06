<?php

namespace Siren\Collaborators\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Facades\CollaboratorAliases;
use Siren\Collaborators\Core\Facades\Collaborators;
use Siren\Collaborators\Core\Listeners\RegisterCollaboratorFieldStrategies;
use Siren\Collaborators\Core\Listeners\RegisterCoreCollaboratorResolvers;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;
use Siren\Organizations\Core\Interfaces\OrganizationTrial;
use Siren\Organizations\Core\Services\NoOrganizationTrial;
use Siren\Organizations\Core\Services\OpenOrganizationOutreachGate;

final class Initializer implements HasFacades, HasListeners, HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            // Every organization may reach people unless the platform binds
            // a stricter gate. Siren Cloud does, until the owner's email is
            // confirmed.
            OpenOrganizationOutreachGate::class => OrganizationOutreachGate::class,
            // No organization is on a trial unless the platform says so.
            // Siren Cloud does, from the org's subscription.
            NoOrganizationTrial::class => OrganizationTrial::class,
        ];
    }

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
