<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Events\CustomerIdentitySplit;
use Siren\Customers\Core\Events\CustomerLinkedToCollaborator;
use Siren\Customers\Core\Events\CustomersMerged;
use Siren\Customers\Core\Events\CustomerUnlinkedFromCollaborator;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Throwable;

/**
 * Writes the activity of a customer's links, merges and splits, on the
 * customer's feed and on each collaborator's it changes. A note names a
 * customer by its Siren number, never by a name or email.
 *
 * @implements CanHandle<CustomerLinkedToCollaborator|CustomerUnlinkedFromCollaborator|CustomersMerged|CustomerIdentitySplit>
 */
class CreateNotesForCustomerChanges implements CanHandle
{
    public const SOURCE_TYPE = 'customer';

    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CustomerLinkedToCollaborator|CustomerUnlinkedFromCollaborator|CustomersMerged|CustomerIdentitySplit $event
     */
    public function handle(Event $event): void
    {
        try {
            match (true) {
                $event instanceof CustomerLinkedToCollaborator => $this->link(RegisterCustomerNoteBlueprints::CUSTOMER_LINKED, $event->getCustomerId(), $event->getCollaboratorId(), $event->getActorId()),
                $event instanceof CustomerUnlinkedFromCollaborator => $this->link(RegisterCustomerNoteBlueprints::CUSTOMER_UNLINKED, $event->getCustomerId(), $event->getCollaboratorId(), $event->getActorId()),
                $event instanceof CustomersMerged => $this->merged($event),
                default => $this->split($event),
            };
        } catch (Throwable $e) {
            $this->logger->error('Could not write the activity of a customer change.', ['event' => $event::getId(), 'error' => get_class($e)]);
        }
    }

    protected function link(string $key, int $customerId, int $collaboratorId, ?int $actorId): void
    {
        // The event names the member who made the change. With none, the
        // engine did, and the note says so.
        $this->notes->createNote($key, self::SOURCE_TYPE, $customerId, [
            ['sourceId' => $customerId, 'sourceType' => self::SOURCE_TYPE],
            ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
            ...$this->member->sourcesForId($actorId),
        ], $this->member->detailsForId($actorId));
    }

    protected function merged(CustomersMerged $event): void
    {
        $survivorId = $event->getSurvivorId();
        $sources = [['sourceId' => $survivorId, 'sourceType' => self::SOURCE_TYPE]];

        foreach ($event->getMergedIds() as $mergedId) {
            $sources[] = ['sourceId' => $mergedId, 'sourceType' => self::SOURCE_TYPE];
        }

        $labels = implode(', ', array_map(static fn (int $id): string => CustomerPresenter::label($id), $event->getMergedIds()));
        $this->notes->createNote(RegisterCustomerNoteBlueprints::CUSTOMERS_MERGED, self::SOURCE_TYPE, $survivorId, $sources, ['mergedLabels' => $labels]);

        foreach ($event->getUnlinkedCollaboratorIds() as $collaboratorId) {
            $this->notes->createNote(RegisterCustomerNoteBlueprints::CUSTOMER_MERGE_UNLINKED, self::SOURCE_TYPE, $survivorId, [
                ['sourceId' => $survivorId, 'sourceType' => self::SOURCE_TYPE],
                ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'],
            ]);
        }
    }

    protected function split(CustomerIdentitySplit $event): void
    {
        $this->notes->createNote(RegisterCustomerNoteBlueprints::CUSTOMER_SPLIT, self::SOURCE_TYPE, $event->getFromId(), [
            ['sourceId' => $event->getFromId(), 'sourceType' => self::SOURCE_TYPE],
            ['sourceId' => $event->getIntoId(), 'sourceType' => self::SOURCE_TYPE],
        ], ['splitLabel' => CustomerPresenter::label($event->getIntoId())]);
    }
}
