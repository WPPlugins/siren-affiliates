<?php

namespace Siren\Notes\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\SaleEarnedNothing;
use Siren\Engagements\Core\Events\EngagementNotTriggered;
use Siren\Engagements\Core\Events\EngagementsExpired;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementNotTriggered;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementsExpired;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRewardNotIssued;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForSaleEarnedNothing;
use Siren\Notes\Engine\Service\Listeners\RegisterNearMissNoteBlueprints;
use Siren\Obligations\Core\Events\RewardNotIssued;

/**
 * Notes the near misses of the engine: something matched a program or a
 * collaborator and was then dropped, and Siren says why on the records it
 * touched. Something that matched nothing writes nothing.
 *
 * It sits beside {@see Initializer} so the near-miss notes are one unit.
 */
final class NearMissInitializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            NoteBlueprintRegistryInitiated::class => RegisterNearMissNoteBlueprints::class,
            SaleEarnedNothing::class => CreateNoteForSaleEarnedNothing::class,
            EngagementsExpired::class => CreateNoteForEngagementsExpired::class,
            EngagementNotTriggered::class => CreateNoteForEngagementNotTriggered::class,
            RewardNotIssued::class => CreateNoteForRewardNotIssued::class,
        ];
    }
}
