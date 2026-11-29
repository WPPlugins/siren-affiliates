<?php

namespace Siren\Opportunities\Service\Contributors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Opportunities\Service\Services\CollaboratorReactivation;
use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * The Status & Repair screen's line for the job that sets back the
 * opportunities the old sign-in rule set aside for collaborators: done, not
 * started yet, running, trying again after a failed pass, or stopped after
 * its last try.
 *
 * While no pass has failed, reading the row marks the job done when no
 * opportunity is invalid, so a fresh install, or a site the upgrade step
 * skipped, reads "Done" at once instead of waiting for the first daily
 * check.
 *
 * @phpstan-import-type StatusRow from StatusContributor
 */
class CollaboratorReactivationStatusContributor implements StatusContributor
{
    private const LABEL = 'Opportunities set aside at sign-in';

    public function __construct(protected CollaboratorReactivation $reactivation)
    {
    }

    public function getKey(): string
    {
        return 'collaborator-reactivation';
    }

    public function getLabel(): string
    {
        return 'Collaborator sign-ins';
    }

    /**
     * @return list<StatusRow>
     */
    public function getRows(): array
    {
        if (!$this->reactivation->keepsOpportunities()) {
            return [['label' => self::LABEL, 'value' => 'Siren Cloud keeps them', 'status' => 'info']];
        }

        try {
            if ($this->reactivation->isDone()) {
                return [['label' => self::LABEL, 'value' => 'Done', 'status' => 'ok']];
            }

            $failedPasses = $this->reactivation->failedPasses();

            if ($failedPasses === 0) {
                if ($this->reactivation->finishIfNothingIsInvalid()) {
                    return [['label' => self::LABEL, 'value' => 'Done', 'status' => 'ok']];
                }

                if (!$this->reactivation->hasStarted()) {
                    return [['label' => self::LABEL, 'value' => 'Not started yet', 'status' => 'info', 'detail' => 'It starts within the hour.']];
                }

                return [['label' => self::LABEL, 'value' => 'Setting back', 'status' => 'info']];
            }

            $failedRows = $this->reactivation->lastFailedRows();
            $detail = sprintf(
                'The last pass could not check %d %s. The log names each one.',
                $failedRows,
                $failedRows === 1 ? 'opportunity' : 'opportunities'
            );

            if ($this->reactivation->hasStopped()) {
                return [['label' => self::LABEL, 'value' => sprintf('Stopped after %d tries', $failedPasses), 'status' => 'error', 'detail' => $detail]];
            }

            return [[
                'label' => self::LABEL,
                'value' => sprintf('Trying again (%d of %d tries failed)', $failedPasses, CollaboratorReactivation::MAX_FAILED_PASSES),
                'status' => 'warn',
                'detail' => $detail,
            ]];
        } catch (DatastoreErrorException $e) {
            return [['label' => self::LABEL, 'value' => 'Could not be read', 'status' => 'error', 'detail' => $e->getMessage()]];
        }
    }
}
