<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;

/**
 * Finds the records a refund touches, so its note shows in their feeds too.
 *
 * A refund on a sale changes the rewards earned on it. The note links each
 * conversion on the transaction, the obligation that conversion earned, and
 * the collaborator who earned it. A record that cannot be read leaves its
 * link out and never stops the note.
 *
 * Nothing is remembered between calls. A refund recalculates the rewards on
 * its sale, which replaces obligations, so each note reads the records as they
 * are when it is written.
 */
class RefundNoteSources
{
    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return list<array{sourceId: int, sourceType: string}>
     */
    public function forTransaction(int $transactionId): array
    {
        $sources = [];

        try {
            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        foreach ($conversions as $conversion) {
            $sources[] = ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'];

            if ($conversion->getObligationId() !== null) {
                $sources[] = ['sourceId' => $conversion->getObligationId(), 'sourceType' => 'obligation'];
            }

            $collaboratorId = $this->collaboratorOf($conversion);

            if ($collaboratorId !== null) {
                $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
            }
        }

        return array_values(array_unique($sources, SORT_REGULAR));
    }

    protected function collaboratorOf(Conversion $conversion): ?int
    {
        try {
            /** @var Engagement $engagement */
            $engagement = $this->engagements->find($conversion->getEngagementId());

            return $engagement->getCollaboratorId();
        } catch (RecordNotFoundException $e) {
            // The engagement is gone, so the collaborator link is left out.
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }
}
