<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Throwable;

/**
 * Writes the notes that say what happened to a payout that was not paid.
 *
 * A payout note links the payout, its collaborator, its fulfillment and the
 * obligations it covers, so it shows in the activity of each. A payout that
 * covers more than {@see OBLIGATION_LINK_LIMIT} obligations links the first
 * that many, which keeps one note to one bounded read and a bounded number of
 * links. The payout, collaborator and fulfillment feeds are never cut.
 *
 * A note names and links a member only when its event carries one: the member
 * who started a manual action, read where the request began. This never asks
 * who is signed in, because a scheduled task can run inside a visitor's page
 * load. An automatic run carries no member and the note reads as Siren's own.
 * The note stores no address. It links the member, and the address is read
 * from the member's record when the note is shown.
 *
 * A note that cannot be written is logged and never undoes the payout state
 * it describes.
 */
class PayoutOutcomeNoteWriter
{
    /** The most obligations one note links. */
    public const OBLIGATION_LINK_LIMIT = 25;

    public function __construct(
        protected NoteCreateService $notes,
        protected ObligationDatastore $obligations,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Writes a note about a payout.
     *
     * @param array<string, scalar|null> $details
     */
    public function writeForPayout(string $key, Payout $payout, array $details, ?PayoutActor $actor = null): void
    {
        $sources = [
            ['sourceId' => $payout->getId(), 'sourceType' => 'payout'],
            ['sourceId' => $payout->getCollaboratorId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $payout->getFulfillmentId(), 'sourceType' => 'fulfillment'],
        ];

        foreach ($this->obligationsOf($payout) as $obligation) {
            $sources[] = ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'];
        }

        $this->write($key, 'payout', $payout->getId(), $sources, $details, $actor);
    }

    /**
     * Writes a note about a collaborator and the obligations it names.
     *
     * @param list<Obligation> $obligations
     * @param array<string, scalar|null> $details
     */
    public function writeForCollaborator(string $key, int $collaboratorId, array $obligations, array $details, ?PayoutActor $actor = null): void
    {
        $sources = [['sourceId' => $collaboratorId, 'sourceType' => 'collaborator']];

        foreach (array_slice($obligations, 0, self::OBLIGATION_LINK_LIMIT) as $obligation) {
            $sources[] = ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'];
        }

        $this->write($key, 'collaborator', $collaboratorId, $sources, $details, $actor);
    }

    /**
     * @param list<array{sourceId: int, sourceType: string}> $sources
     * @param array<string, scalar|null> $details
     */
    protected function write(string $key, string $creationSource, int $creationSourceId, array $sources, array $details, ?PayoutActor $actor): void
    {
        if ($actor !== null) {
            $sources[] = ['sourceId' => $actor->id, 'sourceType' => ActingMember::SOURCE_TYPE];
            $details += ['memberEmail' => ActingMember::A_MEMBER];
        }

        try {
            $this->notes->createNote(
                $key,
                $creationSource,
                $creationSourceId,
                $sources,
                $details
            );
        } catch (Throwable $e) {
            $this->logger->error('Could not note a payout outcome: ' . $e->getMessage(), ['exception' => $e, 'key' => $key]);
        }
    }

    /**
     * The obligations the payout covers, up to the link limit.
     *
     * @return list<Obligation>
     */
    protected function obligationsOf(Payout $payout): array
    {
        try {
            /** @var Obligation[] $found */
            $found = $this->obligations->andWhere(
                [['column' => 'payoutId', 'operator' => '=', 'value' => $payout->getId()]],
                self::OBLIGATION_LINK_LIMIT,
                null,
                'id',
                'ASC'
            );
        } catch (Throwable $e) {
            // The note still reaches the payout, fulfillment and collaborator.
            $this->logger->error('Could not read the obligations a payout note links: ' . $e->getMessage(), ['exception' => $e]);

            return [];
        }

        return array_values($found);
    }
}
