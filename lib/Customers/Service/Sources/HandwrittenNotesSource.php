<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Service\Services\HandwrittenNoteService;

/**
 * The notes members wrote by hand on the shopper's records: their activity
 * records, the engagements on them, the conversions and rewards those
 * engagements earned, and the sales they converted or that were recorded on them.
 *
 * What a member types is free text and can name the shopper, so erasure
 * removes these notes whole, with every earlier version and the text of a
 * deleted note, and an export lists them. The notes Siren writes hold no
 * personal data and stay.
 *
 * Register this source before the ones that remove the links it follows from
 * the shopper to their sales.
 */
class HandwrittenNotesSource implements CustomerDataSource
{
    public function __construct(
        protected HandwrittenNoteService $notes,
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected SalesSource $sales
    ) {
    }

    public static function getId(): string
    {
        return 'handwritten-notes';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $items = [];

        foreach ($this->notesOf($subject) as $note) {
            $items[] = new CustomerDataItem(
                'siren-customer-notes',
                'Referral program: notes',
                'note-' . $note->getId(),
                [
                    'Note' => $this->withoutNames((string) $note->getBody()),
                    'Written' => $note->getCreatedDate()->format('Y-m-d H:i:s'),
                ]
            );
        }

        foreach ($this->versionsOf($subject) as $version) {
            $items[] = new CustomerDataItem(
                'siren-customer-notes',
                'Referral program: notes',
                'note-version-' . $version->getId(),
                [
                    'Note' => $this->withoutNames($version->getBody()),
                    'Written' => (string) $version->getWrittenDate()?->format('Y-m-d H:i:s'),
                ]
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $removed = 0;

        try {
            foreach ($this->recordsOf($subject) as $type => $ids) {
                $removed += $this->notes->eraseForRecords($type, $ids);
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not remove the notes written about this customer\'s records. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($removed);
    }

    /**
     * The text as written, with each named record shown by its type and number,
     * such as "Collaborator #12". The export shows what staff wrote about the
     * shopper and never the name of a record the text points at.
     */
    protected function withoutNames(string $body): string
    {
        $labels = [];

        foreach (HandwrittenNote::tokensIn($body) as $token) {
            $labels[$token['sourceType'] . ':' . $token['sourceId']] = HandwrittenNote::fallbackLabel($token['sourceType'], $token['sourceId']);
        }

        return HandwrittenNote::plain($body, $labels);
    }

    /**
     * @return list<Note>
     * @throws DatastoreErrorException
     */
    protected function notesOf(CustomerDataSubject $subject): array
    {
        $found = [];

        foreach ($this->recordsOf($subject) as $type => $ids) {
            foreach ($this->notes->handwrittenNotesOn($type, $ids) as $note) {
                $found[$note->getId()] = $note;
            }
        }

        return array_values($found);
    }

    /**
     * What notes about the shopper used to say, and what deleted notes about
     * them said.
     *
     * @return list<NoteVersion>
     * @throws DatastoreErrorException
     */
    protected function versionsOf(CustomerDataSubject $subject): array
    {
        $found = [];

        foreach ($this->recordsOf($subject) as $type => $ids) {
            foreach ($this->notes->versionsOn($type, $ids) as $version) {
                $found[$version->getId()] = $version;
            }
        }

        return array_values($found);
    }

    /**
     * The shopper's records a note can sit on, by note source type.
     *
     * @return array<string, list<int>>
     * @throws DatastoreErrorException
     */
    protected function recordsOf(CustomerDataSubject $subject): array
    {
        $engagementIds = [];

        foreach ($subject->getOpportunityIds() as $opportunityId) {
            /** @var list<Engagement> $engagements */
            $engagements = $this->engagements->getEngagementsForOpportunity($opportunityId);

            foreach ($engagements as $engagement) {
                $engagementIds[] = $engagement->getId();
            }
        }

        $conversionIds = [];
        $obligationIds = [];

        foreach (array_chunk(array_values(array_unique($engagementIds)), 100) as $chunk) {
            /** @var list<Conversion> $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'engagementId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($conversions as $conversion) {
                $conversionIds[] = $conversion->getId();

                if ($conversion->getObligationId() !== null) {
                    $obligationIds[] = $conversion->getObligationId();
                }
            }
        }

        $transactionIds = array_map(
            static fn(array $sale): int => $sale['transaction']->getId(),
            $this->sales->transactionsOf($subject)
        );

        return array_filter([
            'opportunity' => $subject->getOpportunityIds(),
            'engagement' => array_values(array_unique($engagementIds)),
            'transaction' => array_values(array_unique($transactionIds)),
            'conversion' => array_values(array_unique($conversionIds)),
            'obligation' => array_values(array_unique($obligationIds)),
        ]);
    }
}
