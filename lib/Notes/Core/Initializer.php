<?php

namespace Siren\Notes\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Notes\Core\Facades\Notes;
use Siren\Notes\Core\Facades\NoteSources;
use Siren\Notes\Core\Listeners\RegisterBlueprintKeyNoteSearcher;
use Siren\Notes\Core\Listeners\RegisterCoreNoteBlueprints;
use Siren\Notes\Core\Listeners\RegisterCoreNoteResolvers;
use Siren\Notes\Core\Listeners\RegisterHandwrittenNoteBlueprints;
use Siren\Notes\Core\Listeners\RegisterHandwrittenNoteSearcher;
use Siren\Notes\Core\Listeners\RegisterNoteFieldStrategies;
use Siren\Notes\Core\Listeners\RegisterSetupNoteBlueprints;
use Siren\Notes\Core\Listeners\RegisterSaleRuleNoteBlueprints;

class Initializer implements HasFacades, HasListeners
{
    /**
     * @inheritDoc
     */
    public function getFacades(): array
    {
        return [
            Notes::instance(),
            NoteSources::instance(),
        ];
    }

    public function getListeners(): array
    {
        return [
            NoteBlueprintRegistryInitiated::class => [RegisterCoreNoteBlueprints::class, RegisterSetupNoteBlueprints::class, RegisterHandwrittenNoteBlueprints::class, RegisterSaleRuleNoteBlueprints::class],
            NoteResolverRegistryInitiated::class => RegisterCoreNoteResolvers::class,
            NoteSearchRegistryInitiated::class => [RegisterBlueprintKeyNoteSearcher::class, RegisterHandwrittenNoteSearcher::class],
            FieldStrategyRegistryInitiated::class => RegisterNoteFieldStrategies::class,
        ];
    }
}
