<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\EngagementsExpired;
use Siren\Notes\Engine\Service\Support\NearMissNoteWriter;
use Siren\Notes\Engine\Service\Support\NearMissWords;

/**
 * Says on a program that a conversion arrived after its attribution window,
 * and that Siren ended the engagements that were past it.
 *
 * It says only what happened to those engagements. Another engagement in the
 * program may still have earned the conversion, so the note does not claim
 * the sale paid nothing. The note links the program, the opportunity, the
 * engagements that ended and their collaborators. It names the sale in its
 * words but does not link it. The sale's own feed says what it earned, and
 * linking both would put two notes about one sale side by side.
 *
 * @see EngagementsExpired
 * @see RegisterNearMissNoteBlueprints
 * @implements CanHandle<EngagementsExpired>
 */
class CreateNoteForEngagementsExpired implements CanHandle
{
    public const KEY = 'engagements_expired_by_conversion';

    public function __construct(protected NearMissNoteWriter $writer)
    {
    }

    /**
     * @param EngagementsExpired $event
     */
    public function handle(Event $event): void
    {
        $sources = [
            ['sourceId' => $event->program->getId(), 'sourceType' => 'program'],
            ['sourceId' => $event->opportunityId, 'sourceType' => 'opportunity'],
        ];

        foreach ($event->engagements as $engagement) {
            $sources[] = ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'];
            $sources[] = ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'];
        }

        $this->writer->write(self::KEY, 'program', $event->program->getId(), $sources, [
            'subject' => $event->transaction !== null ? 'transaction #' . $event->transaction->getId() : 'a conversion',
            'window' => NearMissWords::windowAdjective($event->expirySeconds),
            'ended' => NearMissWords::engagements(count($event->engagements)),
        ]);
    }
}
