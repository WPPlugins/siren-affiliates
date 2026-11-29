<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Events\PayoutsNotGenerated;
use Siren\Notes\Engine\Service\Support\PayoutNoteWords;
use Siren\Notes\Engine\Service\Support\PayoutOutcomeNoteWriter;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Says on a collaborator and on their rewards that Siren left the rewards out
 * of payout generation, because the collaborator is in the trash or deleted,
 * or because they are on their way in and aren't active yet.
 *
 * No payout exists yet, so the note links the collaborator and the
 * obligations, up to the writer's link limit.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints
 * @implements CanHandle<PayoutsNotGenerated>
 */
class CreateNoteForPayoutsNotGenerated implements CanHandle
{
    public const KEY = 'payouts_not_generated';

    /** The note for rewards left because the collaborator isn't active yet. */
    public const KEY_NOT_YET_ACTIVE = 'payouts_not_generated_not_active';

    public function __construct(protected PayoutOutcomeNoteWriter $writer)
    {
    }

    /**
     * @param PayoutsNotGenerated $event
     */
    public function handle(Event $event): void
    {
        $obligations = $event->getObligations();

        if ($obligations === []) {
            return;
        }

        $this->writer->writeForCollaborator(
            $event->getReason() === PayoutSkipReasons::CollaboratorNotYetActive ? self::KEY_NOT_YET_ACTIVE : self::KEY,
            $event->getCollaboratorId(),
            $obligations,
            ['rewards' => PayoutNoteWords::obligations(array_map(static fn(Obligation $o): int => $o->getId(), $obligations))],
            $event->getActor()
        );
    }
}
