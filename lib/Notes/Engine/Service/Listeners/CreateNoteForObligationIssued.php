<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Obligations\Core\Events\ObligationIssued;

/**
 * Creates a note when an obligation is issued.
 *
 * Captures the obligation, the originating conversion (if present) with its transaction
 * and program, and the collaborator as note sources so the note appears in each entity's timeline.
 *
 * @see \Siren\Obligations\Core\Events\ObligationIssued
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForObligationIssued implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ConversionDatastore $conversionDatastore,
        protected EngagementDatastore $engagementDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ObligationIssued event by creating a note with obligation, conversion, and collaborator sources.
     *
     * @param ObligationIssued $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $obligation = $event->getObligation();
        $conversionId = $event->getConversionId();

        $sources = [
            ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'],
            ['sourceId' => $obligation->getCollaboratorId(), 'sourceType' => 'collaborator'],
        ];

        if ($conversionId !== null) {
            $sources[] = ['sourceId' => $conversionId, 'sourceType' => 'conversion'];

            // The issuer usually knows the sale and the program, so nothing is
            // read back. An issuer that does not say, such as a recalculation
            // replacing a reward, leaves them to be read from the conversion.
            if ($event->getTransactionId() !== null || $event->getProgramId() !== null) {
                if ($event->getTransactionId() !== null) {
                    $sources[] = ['sourceId' => $event->getTransactionId(), 'sourceType' => 'transaction'];
                }

                if ($event->getProgramId() !== null) {
                    $sources[] = ['sourceId' => $event->getProgramId(), 'sourceType' => 'program'];
                }
            } else {
                $sources = [...$sources, ...$this->sourcesOfConversion($conversionId)];
            }
        }

        try {
            $this->noteCreateService->createNote(
                'obligation_issued',
                'obligation',
                $obligation->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The transaction and program behind the conversion that earned the obligation.
     *
     * A record that cannot be read leaves its link out, and the note is still written.
     *
     * @return list<array{sourceId: int, sourceType: string}>
     */
    protected function sourcesOfConversion(int $conversionId): array
    {
        $sources = [];

        try {
            /** @var \Siren\Conversions\Core\Models\Conversion $conversion */
            $conversion = $this->conversionDatastore->find($conversionId);

            if ($conversion->getTransactionId() !== null) {
                $sources[] = ['sourceId' => $conversion->getTransactionId(), 'sourceType' => 'transaction'];
            }

            /** @var \Siren\Engagements\Core\Models\Engagement $engagement */
            $engagement = $this->engagementDatastore->find($conversion->getEngagementId());
            $sources[] = ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'];
        } catch (RecordNotFoundException $e) {
            // The record is gone. There is nothing more to link.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return $sources;
    }
}
