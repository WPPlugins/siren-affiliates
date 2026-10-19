<?php

namespace Siren\Collaborators\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Core\Exceptions\TrackingCodeTakenException;
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;

/**
 * Saves the tracking code sent with a collaborator create or update request.
 *
 * On create, the collaborator already has a code by the time this runs:
 * GenerateCollaboratorTrackingAlias writes one as soon as the record exists.
 * The request carries a code too, either the one the caller chose or one the
 * create middleware generated to the organization's configured length. That
 * second code used to be added beside the first, so every new collaborator
 * held two codes and both credited them. The request's code now replaces the
 * first, and a new collaborator has one.
 *
 * On update, the new code is added and the old one is kept, so links shared
 * under the old code keep working.
 *
 * A code another collaborator holds is refused with 400. The request
 * validation reports that first with a field message. This is the check that
 * holds when two requests race.
 *
 * @see TrackingCodeService
 * @extends CanHandle<CollaboratorActionEvent>
 */
class SaveCollaboratorTrackingAlias implements CanHandle
{
    protected TrackingCodeService $trackingCodes;
    protected LoggerStrategy $logger;

    public function __construct(
        TrackingCodeService $trackingCodes,
        LoggerStrategy $logger
    ) {
        $this->trackingCodes = $trackingCodes;
        $this->logger = $logger;
    }

    /**
     * @param CollaboratorActionEvent $event
     * @return void
     * @throws RestException When the code is taken (400) or cannot be saved (500).
     */
    public function handle(Event $event): void
    {
        $request = $event->getRequest();
        $action = $event->getAction();

        if ($action !== ActionTypes::Create && $action !== ActionTypes::Update) {
            return;
        }

        $trackingId = $request->getParam('trackingId');

        if (!is_string($trackingId) || $trackingId === '') {
            return;
        }

        try {
            $this->trackingCodes->assign(
                $event->getCollaboratorId(),
                $trackingId,
                $action === ActionTypes::Create
            );
        } catch (TrackingCodeTakenException $e) {
            throw new RestException('Validations failed.', [
                'type' => 'VALIDATION_FAILED',
                'failedValidations' => [[
                    'field' => 'trackingId',
                    'message' => 'trackingId is already in use by another collaborator. Tracking codes ignore upper and lower case.',
                    'type' => 'DUPLICATE_ENTRY',
                    'context' => [],
                ]],
            ], 400);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not save the tracking code of collaborator ' . $event->getCollaboratorId() . '.');

            throw new RestException('Something went wrong when saving the tracking code.', [], 500);
        }
    }
}
