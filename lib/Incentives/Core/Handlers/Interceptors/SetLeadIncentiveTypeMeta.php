<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Service\IncentiveTypeLocatorService;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * Saves lead incentive configuration when a program is created or updated via REST API.
 *
 * Handles:
 * - payoutPerLead: Fixed amount paid per lead conversion
 * - leadRequalificationDays: Number of days before a lead can qualify again
 *
 * Only processes when incentiveType is a lead-based type (leadFixed, leadPercentageOfValue).
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SetLeadIncentiveTypeMeta implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected IncentiveTypeLocatorService $incentiveTypeLocator;

    /** Lead-based incentive type IDs */
    private const LEAD_INCENTIVE_TYPES = ['leadFixed', 'leadFixedPerConversion', 'leadPercentageOfValue'];

    public function __construct(
        IncentiveConfigDatastore $datastore,
        IncentiveTypeLocatorService $incentiveTypeLocator,
        LoggerStrategy $logger
    ) {
        $this->logger = $logger;
        $this->datastore = $datastore;
        $this->incentiveTypeLocator = $incentiveTypeLocator;
    }

    /**
     * @inheritDoc
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $incentiveType = $this->incentiveTypeLocator->locateIncentiveType($event);

        // Only process for lead-based incentive types
        if (!in_array($incentiveType, self::LEAD_INCENTIVE_TYPES, true)) {
            return;
        }

        $programId = $event->getProgramId();

        try {
            // Save payoutPerLead if provided
            $payoutPerLead = $event->getRequest()->getParam('incentiveTypeArgs.payoutPerLead');
            if ($payoutPerLead !== null) {
                $this->datastore->setConfig(
                    $programId,
                    'payoutPerLead',
                    (int)$payoutPerLead
                );
            }

            // Save leadRequalificationDays if provided
            $leadRequalificationDays = $event->getRequest()->getParam('incentiveTypeArgs.leadRequalificationDays');
            if ($leadRequalificationDays !== null) {
                $this->datastore->setConfig(
                    $programId,
                    'leadRequalificationDays',
                    (int)$leadRequalificationDays
                );
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong while saving lead incentive configuration.', [], 500);
        }
    }
}
