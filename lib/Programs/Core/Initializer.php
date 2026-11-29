<?php

namespace Siren\Programs\Core;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Facades\Programs;
use Siren\Programs\Core\Interfaces\ProgramNameAudience;
use Siren\Programs\Core\Listeners\RegisterCoreProgramResolvers;
use Siren\Programs\Core\Listeners\RegisterProgramFieldStrategies;
use Siren\Programs\Core\Interfaces\AccountInviteAudience;
use Siren\Programs\Core\Interfaces\GroupMembersReader;
use Siren\Programs\Core\Interfaces\MoneyDistributorsReader;
use Siren\Programs\Core\Interfaces\PendingApplications;
use Siren\Programs\Core\Services\EveryoneReadsProgramNames;
use Siren\Programs\Core\Services\NoAccountInvites;
use Siren\Programs\Core\Services\NoGroupMembers;
use Siren\Programs\Core\Services\NoMoneyDistributors;
use Siren\Programs\Core\Services\NoPendingApplications;

final class Initializer implements HasClassDefinitions, HasFacades, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            // Everyone reads program names. Siren Cloud rebinds this in a
            // service initializer, which loads after every core one (A164).
            EveryoneReadsProgramNames::class => ProgramNameAudience::class,
            // The defaults the money reader and the invite preview fall back
            // to, bound here so the editions that ship distributors, and Siren
            // Cloud's application forms and accounts, rebind them in a service
            // initializer after this one. Lite ships no distributors, and the
            // editions without application forms record no application. Only
            // Siren Cloud has accounts, so the others invite nobody.
            NoMoneyDistributors::class => MoneyDistributorsReader::class,
            NoPendingApplications::class => PendingApplications::class,
            NoAccountInvites::class => AccountInviteAudience::class,
            // The editions without collaborator groups have no members to count. Plus binds the real reader after this one.
            NoGroupMembers::class => GroupMembersReader::class,
        ];
    }

    public function getFacades(): array
    {
        return [
            Programs::instance(),
        ];
    }

    public function getListeners(): array
    {
        return [
            ProgramResolverRegistryInitiated::class => RegisterCoreProgramResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterProgramFieldStrategies::class,
        ];
    }
}
