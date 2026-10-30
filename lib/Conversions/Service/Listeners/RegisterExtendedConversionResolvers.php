<?php

namespace Siren\Conversions\Service\Listeners;

use Siren\Collaborators\Core\Services\CollaboratorLabelService;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;use Siren\EventForwarding\Core\Services\ForwardedBinding;

class RegisterExtendedConversionResolvers implements CanHandle
{
    protected EngagementDatastore $engagementDatastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected TransactionDatastore $transactionDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected MappingDatastore $mappingDatastore;
    protected CollaboratorLabelService $collaboratorLabels;
    protected ProgramDatastore $programDatastore;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        CollaboratorDatastore $collaboratorDatastore,
        TransactionDatastore $transactionDatastore,
        TransactionDetailDatastore $transactionDetailDatastore,
        MappingDatastore $mappingDatastore,
        ProgramDatastore $programDatastore,
        CollaboratorLabelService $collaboratorLabels
    ) {
        $this->collaboratorLabels = $collaboratorLabels;
        $this->engagementDatastore = $engagementDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->transactionDatastore = $transactionDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->mappingDatastore = $mappingDatastore;
        $this->programDatastore = $programDatastore;
    }

    /**
     * Registers extended conversion field resolvers for engagement-related data.
     *
     * @param ConversionResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        // Cache engagements per conversion to avoid multiple queries
        $engagementCache = [];

        $getEngagement = function (Conversion $conversion) use (&$engagementCache) {
            $engagementId = $conversion->getEngagementId();
            if (!isset($engagementCache[$engagementId])) {
                try {
                    $engagementCache[$engagementId] = $this->engagementDatastore->find($engagementId);
                } catch (RecordNotFoundException $e) {
                    $engagementCache[$engagementId] = null;
                }
            }
            return $engagementCache[$engagementId];
        };

        $event->addResolver('engagementScore', function (Conversion $conversion) use ($getEngagement) {
            $engagement = $getEngagement($conversion);
            return $engagement ? $engagement->getScore() : null;
        });

        $event->addResolver('programId', function (Conversion $conversion) use ($getEngagement) {
            $engagement = $getEngagement($conversion);
            return $engagement ? $engagement->getProgramId() : null;
        });

        $event->addResolver('collaboratorId', function (Conversion $conversion) use ($getEngagement) {
            $engagement = $getEngagement($conversion);
            return $engagement ? $engagement->getCollaboratorId() : null;
        });

        $event->addResolver('engagementStatus', function (Conversion $conversion) use ($getEngagement) {
            $engagement = $getEngagement($conversion);
            return $engagement ? $engagement->getStatus() : null;
        });

        // Cache collaborators to avoid N+1 queries
        $collaboratorCache = [];

        $getCollaborator = function (Conversion $conversion) use ($getEngagement, &$collaboratorCache) {
            $engagement = $getEngagement($conversion);
            if (!$engagement) {
                return null;
            }
            $collaboratorId = $engagement->getCollaboratorId();
            if (!isset($collaboratorCache[$collaboratorId])) {
                try {
                    $collaboratorCache[$collaboratorId] = $this->collaboratorDatastore->find($collaboratorId);
                } catch (RecordNotFoundException $e) {
                    $collaboratorCache[$collaboratorId] = null;
                }
            }
            return $collaboratorCache[$collaboratorId];
        };

        $event->addResolver('collaboratorName', function (Conversion $conversion) use ($getCollaborator, $getEngagement) {
            // A trashed collaborator keeps the name with a marker. A deleted
            // one has no name, which the screens show as "Deleted collaborator".
            return $this->collaboratorLabels->label(
                $getCollaborator($conversion),
                $getEngagement($conversion)?->getCollaboratorId()
            );
        });

        // The program the engagement belongs to. Null when the program is gone,
        // so a screen can say the program was deleted.
        $programCache = [];

        $event->addResolver('programName', function (Conversion $conversion) use ($getEngagement, &$programCache) {
            $engagement = $getEngagement($conversion);
            if (!$engagement) {
                return null;
            }
            $programId = $engagement->getProgramId();
            if (!array_key_exists($programId, $programCache)) {
                try {
                    $programCache[$programId] = $this->programDatastore->find($programId);
                } catch (RecordNotFoundException $e) {
                    $programCache[$programId] = null;
                }
            }
            $program = $programCache[$programId];

            return $program instanceof Program ? $program->getName() : null;
        });

        // Cache transactions to avoid N+1 queries
        $transactionCache = [];

        $getTransaction = function (Conversion $conversion) use (&$transactionCache) {
            $transactionId = $conversion->getTransactionId();
            if (!$transactionId) {
                return null;
            }
            if (!isset($transactionCache[$transactionId])) {
                try {
                    $transactionCache[$transactionId] = $this->transactionDatastore->find($transactionId);
                } catch (RecordNotFoundException $e) {
                    $transactionCache[$transactionId] = null;
                }
            }
            return $transactionCache[$transactionId];
        };

        $event->addResolver('transactionStatus', function (Conversion $conversion) use ($getTransaction) {
            $transaction = $getTransaction($conversion);
            return $transaction ? $transaction->getStatus() : null;
        });

        // Cache transaction details for totalValue
        $transactionDetailsCache = [];

        $getTransactionDetails = function (Conversion $conversion) use (&$transactionDetailsCache): array {
            $transactionId = $conversion->getTransactionId();
            if (!$transactionId) {
                return [];
            }
            if (!isset($transactionDetailsCache[$transactionId])) {
                try {
                    $transactionDetailsCache[$transactionId] = $this->transactionDetailDatastore->getDetailsForTransactionId($transactionId);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $transactionDetailsCache[$transactionId] = [];
                }
            }
            return $transactionDetailsCache[$transactionId];
        };

        $event->addResolver('transactionTotal', function (Conversion $conversion) use ($getTransactionDetails) {
            $details = $getTransactionDetails($conversion);
            return array_reduce(
                $details,
                // A detail's value is its unit price, so a line is worth value x quantity.
                fn(int $total, TransactionDetail $detail) => MoneyMath::add($total, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())),
                0
            );
        });

        // Cache transaction mappings to resolve source integration
        $mappingCache = [];

        $getTransactionMapping = function (Conversion $conversion) use (&$mappingCache) {
            $transactionId = $conversion->getTransactionId();
            if (!$transactionId) {
                return null;
            }
            if (!array_key_exists($transactionId, $mappingCache)) {
                try {
                    $results = $this->mappingDatastore->andWhere([
                        ['column' => 'localId', 'operator' => '=', 'value' => $transactionId],
                        ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                        // A migrated transaction also has the migration's own
                        // mapping (externalType "wpmig:property:{id}"). That row
                        // records where it came from, not the order it is for.
                        ['column' => 'externalType', 'operator' => 'NOT LIKE', 'value' => 'wpmig:%'],
                    ], 1);
                    $mappingCache[$transactionId] = Arr::get($results, 0);
                } catch (DatastoreErrorException $e) {
                    $mappingCache[$transactionId] = null;
                }
            }
            return $mappingCache[$transactionId];
        };

        $event->addResolver('transactionSource', function (Conversion $conversion) use ($getTransactionMapping) {
            $type = $getTransactionMapping($conversion)?->getExternalType();

            // A connected site's order is recorded as wc_order@property:5. Show wc_order.
            return $type === null ? null : ForwardedBinding::unqualify($type);
        });

        $event->addResolver('transactionSourceId', function (Conversion $conversion) use ($getTransactionMapping) {
            return $getTransactionMapping($conversion)?->getExternalId();
        });
    }
}
