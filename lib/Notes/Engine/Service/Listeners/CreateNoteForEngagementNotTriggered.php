<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\EngagementNotTriggered;
use Siren\Notes\Engine\Service\Support\NearMissNoteWriter;
use Siren\Notes\Engine\Service\Support\NearMissWords;

/**
 * Says on a collaborator that a visit or coupon was not credited, because the
 * program, the collaborator or the opportunity is not active.
 *
 * The note links the collaborator, the program and the opportunity. The
 * collaborator is named when the note is read, from the record it links.
 *
 * @see EngagementNotTriggered
 * @see \Siren\Engagements\Core\Services\EngagementNotTriggeredAnnouncer Keeps it to one a day.
 * @see RegisterNearMissNoteBlueprints
 * @implements CanHandle<EngagementNotTriggered>
 */
class CreateNoteForEngagementNotTriggered implements CanHandle
{
    public const PROGRAM = 'engagement_not_triggered_program_inactive';
    public const COLLABORATOR = 'engagement_not_triggered_collaborator_inactive';
    public const OPPORTUNITY = 'engagement_not_triggered_opportunity_inactive';

    public function __construct(protected NearMissNoteWriter $writer)
    {
    }

    /**
     * @param EngagementNotTriggered $event
     */
    public function handle(Event $event): void
    {
        $key = match ($event->reason) {
            EngagementNotTriggered::PROGRAM_INACTIVE => self::PROGRAM,
            EngagementNotTriggered::COLLABORATOR_INACTIVE => self::COLLABORATOR,
            EngagementNotTriggered::OPPORTUNITY_INACTIVE => self::OPPORTUNITY,
            default => null,
        };

        if ($key === null) {
            return;
        }

        $sources = [
            ['sourceId' => $event->collaborator->getId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $event->opportunity->getId(), 'sourceType' => 'opportunity'],
        ];

        // A collaborator who is not active is the same in every program, so
        // the note does not pick one to link.
        if ($key !== self::COLLABORATOR) {
            $sources[] = ['sourceId' => $event->program->getId(), 'sourceType' => 'program'];
        }

        $this->writer->write(
            $key,
            'collaborator',
            $event->collaborator->getId(),
            $sources,
            [
                'via' => NearMissWords::via($event->engagementType),
                'statusWord' => NearMissWords::status($event->status),
            ]
        );
    }
}
