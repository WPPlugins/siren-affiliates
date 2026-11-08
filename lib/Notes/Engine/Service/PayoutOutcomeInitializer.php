<?php

namespace Siren\Notes\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Core\Support\ShippedCode;
use Siren\Fulfillments\Core\Events\PayoutSendSkipped;
use Siren\Fulfillments\Core\Events\PayoutsNotGenerated;
use Siren\Fulfillments\Core\Events\PayoutStartedWaiting;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Interfaces\MemberEmailLookup;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutFailed;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutSendSkipped;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutsNotGenerated;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutWaiting;
use Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints;
use Siren\Notes\Engine\Service\Support\NoMemberEmailLookup;

/**
 * Notes a payout that waits, fails or is not sent, and registers the text of
 * those notes.
 *
 * It sits beside {@see Initializer} so the payout outcome notes are one
 * unit.
 */
final class PayoutOutcomeInitializer implements HasClassDefinitions, HasListeners
{
    /**
     * The default member lookup finds nobody. WordPress and Siren Cloud bind
     * their own after this one.
     *
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            NoMemberEmailLookup::class => MemberEmailLookup::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        $listeners = [
            NoteBlueprintRegistryInitiated::class => RegisterPayoutOutcomeNoteBlueprints::class,
            PayoutStartedWaiting::class => CreateNoteForPayoutWaiting::class,
            PayoutSendSkipped::class => CreateNoteForPayoutSendSkipped::class,
            PayoutsNotGenerated::class => CreateNoteForPayoutsNotGenerated::class,
        ];

        // Only an edition that pays out automatically can see a payout fail.
        if (ShippedCode::has(\Siren\Fulfillments\Core\Events\PayoutFailed::class)) {
            $listeners[\Siren\Fulfillments\Core\Events\PayoutFailed::class] = CreateNoteForPayoutFailed::class;
        }

        return $listeners;
    }
}
