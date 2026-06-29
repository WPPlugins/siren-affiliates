<?php

namespace Siren\Collaborators\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocator;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy;

/**
 * Locates a collaborator from the current HTTP request's collaboratorId parameter.
 *
 * This locator is used for headless/API scenarios where the collaborator ID
 * is provided directly in the request body rather than being derived from
 * URL parameters or cookies.
 *
 * @see \Siren\Core\Core\Interfaces\CurrentRequestStrategy
 */
class CollaboratorFromRequest implements CollaboratorLocator
{
    protected CurrentRequestStrategy $requestStrategy;
    protected CollaboratorDatastore $collaborators;

    /**
     * @param CurrentRequestStrategy $requestStrategy Strategy for accessing the current request.
     * @param CollaboratorDatastore $collaborators Datastore for validating collaborator existence.
     */
    public function __construct(
        CurrentRequestStrategy $requestStrategy,
        CollaboratorDatastore  $collaborators
    ) {
        $this->requestStrategy = $requestStrategy;
        $this->collaborators = $collaborators;
    }

    /**
     * Attempts to get the collaborator ID from the current request.
     *
     * Returns null if:
     * - No request has been set
     * - The request has no collaboratorId parameter
     * - The collaborator does not exist in the datastore
     *
     * @return int|null The collaborator ID, or null if not found.
     */
    public function getCollaboratorId(): ?int
    {
        $request = $this->requestStrategy->getCurrentRequest();

        if (!$request) {
            return null;
        }

        $id = $request->getParam('collaboratorId');

        if (!$id) {
            return null;
        }

        try {
            $this->collaborators->find($id);
            return (int) $id;
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Returns the unique identifier for this collaborator locator strategy.
     *
     * @return string
     */
    public static function getId(): string
    {
        return 'collaborator_from_request';
    }
}
