<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;

class RegisterExtendedObligationResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ConversionDatastore $conversionDatastore;
    protected EngagementDatastore $engagementDatastore;
    protected ProgramDatastore $programDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ConversionDatastore $conversionDatastore,
        EngagementDatastore $engagementDatastore,
        ProgramDatastore $programDatastore,
        TransactionDetailDatastore $transactionDetailDatastore
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->conversionDatastore = $conversionDatastore;
        $this->engagementDatastore = $engagementDatastore;
        $this->programDatastore = $programDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
    }

    public function handle(Event $event): void
    {
        $collaboratorCache = [];

        $getCollaborator = function (Obligation $o) use (&$collaboratorCache) {
            $id = $o->getCollaboratorId();
            if (!isset($collaboratorCache[$id])) {
                try {
                    $collaboratorCache[$id] = $this->collaboratorDatastore->find($id);
                } catch (RecordNotFoundException $e) {
                    $collaboratorCache[$id] = null;
                }
            }
            return $collaboratorCache[$id];
        };

        $event->addResolver('collaboratorName', function (Obligation $o) use ($getCollaborator) {
            return $getCollaborator($o)?->getFullName();
        });

        $event->addResolver('collaboratorEmail', function (Obligation $o) use ($getCollaborator) {
            return $getCollaborator($o)?->getEmail();
        });

        // Cache conversions by obligation ID (reverse lookup)
        $conversionCache = [];

        $getConversion = function (Obligation $o) use (&$conversionCache): ?Conversion {
            $obligationId = $o->getId();
            if (!isset($conversionCache[$obligationId])) {
                try {
                    $conversionCache[$obligationId] = $this->conversionDatastore->findBy('obligationId', $obligationId);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $conversionCache[$obligationId] = null;
                }
            }
            return $conversionCache[$obligationId];
        };

        $event->addResolver('conversionId', function (Obligation $o) use ($getConversion) {
            return $getConversion($o)?->getId();
        });

        $event->addResolver('conversionType', function (Obligation $o) use ($getConversion) {
            return $getConversion($o)?->getType();
        });

        $event->addResolver('conversionDate', function (Obligation $o) use ($getConversion) {
            return $getConversion($o)?->getCreatedDate();
        });

        // Conversion amount = transaction total from transaction details
        $transactionDetailsCache = [];

        $event->addResolver('conversionAmount', function (Obligation $o) use ($getConversion, &$transactionDetailsCache) {
            $conversion = $getConversion($o);
            if (!$conversion) {
                return null;
            }
            $transactionId = $conversion->getTransactionId();
            if (!$transactionId) {
                return null;
            }
            if (!isset($transactionDetailsCache[$transactionId])) {
                try {
                    $transactionDetailsCache[$transactionId] = $this->transactionDetailDatastore->getDetailsForTransactionId($transactionId);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $transactionDetailsCache[$transactionId] = [];
                }
            }
            return array_reduce(
                $transactionDetailsCache[$transactionId],
                // A detail's value is the unit price. The line total is value x quantity,
                // which is also what incentive calculations pay on.
                fn(int $total, TransactionDetail $detail) => MoneyMath::add($total, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())),
                0
            );
        });

        // Program info via conversion -> engagement -> program
        $engagementCache = [];

        $getEngagement = function (Obligation $o) use ($getConversion, &$engagementCache) {
            $conversion = $getConversion($o);
            if (!$conversion) {
                return null;
            }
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

        $programCache = [];

        $event->addResolver('programId', function (Obligation $o) use ($getEngagement) {
            return $getEngagement($o)?->getProgramId();
        });

        $event->addResolver('programName', function (Obligation $o) use ($getEngagement, &$programCache) {
            $engagement = $getEngagement($o);
            if (!$engagement) {
                return null;
            }
            $programId = $engagement->getProgramId();
            if (!isset($programCache[$programId])) {
                try {
                    $programCache[$programId] = $this->programDatastore->find($programId);
                } catch (RecordNotFoundException $e) {
                    $programCache[$programId] = null;
                }
            }
            return $programCache[$programId]?->getName();
        });
    }
}
