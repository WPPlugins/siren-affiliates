<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Obligations\Service\Services\EarnedForReader;
use Siren\Programs\Core\Interfaces\ProgramNameAudience;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramLabelService;
use Siren\Collaborators\Core\Services\CollaboratorLabelService;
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
use Siren\Obligations\Core\Services\HeldUntilActive;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Models\ObligationSupersession;

class RegisterExtendedObligationResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ConversionDatastore $conversionDatastore;
    protected EngagementDatastore $engagementDatastore;
    protected ProgramDatastore $programDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected CollaboratorLabelService $collaboratorLabels;
    protected ProgramLabelService $programLabels;
    protected ?ObligationSupersessionDatastore $supersessions;
    protected ?ProgramNameAudience $audience;
    protected ?EarnedForReader $earnedFor;

    /**
     * @param ObligationSupersessionDatastore|null $supersessions Which obligation replaced which. The container always supplies it.
     * @param ProgramNameAudience|null $audience Who may read program names (A175). The container always supplies it. Left out, every caller reads them.
     * @param EarnedForReader|null $earnedFor What earned a reward, in words with no program name (A177). The container always supplies it. Left out, the field is not registered.
     */
    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ConversionDatastore $conversionDatastore,
        EngagementDatastore $engagementDatastore,
        ProgramDatastore $programDatastore,
        TransactionDetailDatastore $transactionDetailDatastore,
        CollaboratorLabelService $collaboratorLabels,
        ProgramLabelService $programLabels,
        ?ObligationSupersessionDatastore $supersessions = null,
        ?ProgramNameAudience $audience = null,
        ?EarnedForReader $earnedFor = null
    ) {
        $this->audience = $audience;
        $this->earnedFor = $earnedFor;
        $this->supersessions = $supersessions;
        $this->collaboratorLabels = $collaboratorLabels;
        $this->programLabels = $programLabels;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->conversionDatastore = $conversionDatastore;
        $this->engagementDatastore = $engagementDatastore;
        $this->programDatastore = $programDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ObligationResolverRegistryInitiated) {
            return;
        }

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
            // A trashed collaborator keeps the name with a marker. A deleted
            // one has no name, which the screens show as "Deleted collaborator".
            return $this->collaboratorLabels->label($getCollaborator($o), $o->getCollaboratorId());
        });

        $event->addResolver('collaboratorEmail', function (Obligation $o) use ($getCollaborator) {
            return $getCollaborator($o)?->getEmail();
        });

        // Earned, and paid once the collaborator is active. See HeldUntilActive.
        $event->addResolver('heldUntilActive', function (Obligation $o) use ($getCollaborator) {
            return HeldUntilActive::applies($o->getStatus(), $getCollaborator($o)?->getStatus());
        });

        // Cache conversions by obligation ID (reverse lookup)
        $conversionCache = [];

        $supersessionCache = [];

        // The obligation's own supersession rows: the one that rejected it,
        // and the one that made it. See ObligationSupersession.
        $getSupersessions = function (Obligation $o) use (&$supersessionCache): array {
            $id = $o->getId();
            if (!isset($supersessionCache[$id])) {
                $supersessionCache[$id] = ['superseded' => null, 'supersedes' => []];
                if ($this->supersessions !== null) {
                    try {
                        $rows = array_merge(
                            $this->supersessions->andWhere([['column' => 'supersededObligationId', 'operator' => '=', 'value' => $id]], 1),
                            $this->supersessions->andWhere([['column' => 'supersedingObligationId', 'operator' => '=', 'value' => $id]])
                        );
                        foreach ($rows as $row) {
                            /** @var ObligationSupersession $row */
                            if ($row->getSupersededObligationId() === $id) {
                                $supersessionCache[$id]['superseded'] = $row;
                            } elseif ($row->getSupersedingObligationId() === $id) {
                                $supersessionCache[$id]['supersedes'][] = $row;
                            }
                        }
                    } catch (\Throwable $e) {
                        // The links are left out, as on a site that reads
                        // its records from Siren Cloud. The obligation still reads.
                    }
                }
            }
            return $supersessionCache[$id];
        };

        $getConversion = function (Obligation $o) use (&$conversionCache, $getSupersessions): ?Conversion {
            $obligationId = $o->getId();
            if (!isset($conversionCache[$obligationId])) {
                // A conversion names its newest obligation. One that was
                // replaced reaches its conversion through what replaced it.
                $lookup = $obligationId;
                $seen = [];
                $conversionCache[$obligationId] = null;
                while ($lookup !== null && !isset($seen[$lookup])) {
                    $seen[$lookup] = true;
                    try {
                        $conversionCache[$obligationId] = $this->conversionDatastore->findBy('obligationId', $lookup);
                        break;
                    } catch (RecordNotFoundException|DatastoreErrorException $e) {
                        $superseded = $lookup === $obligationId ? $getSupersessions($o)['superseded'] : $this->supersededRow($lookup);
                        $lookup = $superseded?->getSupersedingObligationId();
                    }
                }
            }
            return $conversionCache[$obligationId];
        };

        // The obligation that replaced this one after its sale changed, and
        // the ones this one replaced. See ObligationRecalculationService.
        $event->addResolver('supersededBy', function (Obligation $o) use ($getSupersessions) {
            $row = $getSupersessions($o)['superseded'];
            return $row === null ? null : [
                'obligationId' => $row->getSupersedingObligationId(),
                'reason' => $row->getReason(),
                'changeReference' => $row->getChangeReference(),
                'transactionId' => $row->getTransactionId(),
                'date' => $row->getCreatedDate()->format(DATE_ATOM),
            ];
        });

        $event->addResolver('supersedes', function (Obligation $o) use ($getSupersessions) {
            return array_map(fn(ObligationSupersession $row) => [
                'obligationId' => $row->getSupersededObligationId(),
                'reason' => $row->getReason(),
                'changeReference' => $row->getChangeReference(),
                'transactionId' => $row->getTransactionId(),
                'date' => $row->getCreatedDate()->format(DATE_ATOM),
            ], $getSupersessions($o)['supersedes']);
        });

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

        if ($this->earnedFor !== null) {
            $event->addResolver('earnedFor', fn(Obligation $o) => $this->earnedFor->forObligation($o));
        }

        // Program ids and names are for the people who manage programs (A164,
        // A175). A collaborator's request for them gets rows without them.
        if ($this->audience !== null && !$this->audience->readsProgramNames()) {
            return;
        }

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
            $program = $programCache[$programId];

            return $this->programLabels->label($program instanceof Program ? $program : null, $programId);
        });
    }

    protected function supersededRow(int $obligationId): ?ObligationSupersession
    {
        if ($this->supersessions === null) {
            return null;
        }

        try {
            $rows = $this->supersessions->andWhere([
                ['column' => 'supersededObligationId', 'operator' => '=', 'value' => $obligationId],
            ], 1);
        } catch (\Throwable $e) {
            return null;
        }

        $row = $rows[0] ?? null;

        return $row instanceof ObligationSupersession ? $row : null;
    }
}
