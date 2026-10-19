<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Organizations\Core\Models\OrgWideRecords;

/**
 * Middleware that auto-filters list endpoints by the current user's collaborator ID.
 *
 * For non-admin users who are collaborators, this middleware automatically injects
 * a `collaboratorId` filter to ensure they only see their own records.
 *
 * Admin users bypass this filter and can see all records.
 *
 * Intended for use on list endpoints like GET /obligations, GET /engagements where
 * collaborators should only see records associated with them.
 *
 * Usage in controller middleware:
 * ```php
 * new AutoFilterByOwnerMiddleware(
 *     collaboratorDatastore: $this->collaboratorDatastore,
 *     filterParam: 'collaboratorId' // The filter parameter name
 * )
 * ```
 *
 * @see \Siren\Obligations\Rest\Service\GetObligations Example usage
 */
class AutoFilterByOwnerMiddleware implements Middleware
{
    protected CollaboratorDatastore $collaboratorDatastore;

    /**
     * The request parameter name to inject for filtering.
     */
    protected string $filterParam;

    /**
     * The model class to check admin capability against.
     */
    protected string $modelClass;

    /**
     * @param CollaboratorDatastore $collaboratorDatastore Datastore for resolving user-to-collaborator mapping
     * @param string $filterParam The parameter name to inject (default: 'collaboratorId')
     * @param string $modelClass The model class to check capability against (default: Collaborator::class)
     */
    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        string $filterParam = 'collaboratorId',
        string $modelClass = Collaborator::class
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->filterParam = $filterParam;
        $this->modelClass = $modelClass;
    }

    /**
     * Process the request and auto-inject collaborator filter for non-admin users.
     *
     * @param Request $request
     * @return void
     * @throws AuthorizationException If the user is not authenticated or not a collaborator
     */
    public function process(Request $request): void
    {
        $user = $request->getUser();

        if (!$user) {
            throw new AuthorizationException("Authentication required.");
        }

        // Only holders of the org-wide marker see unfiltered lists. A Read
        // grant on the model itself is NOT enough — collaborators hold Read
        // on their portal models by design, so checking the model here would
        // silently disable the owner filter for exactly the audience it
        // exists to scope.
        if ($user->canDoAction(new Action(ActionTypes::Read, OrgWideRecords::class))) {
            return;
        }

        // User doesn't have admin capability - they must be a collaborator
        // Auto-inject their collaborator ID as a filter
        try {
            $collaborator = $this->collaboratorDatastore->getCollaboratorFromUserId($user->getId());

            // Set the filter parameter to restrict results to this collaborator's records
            $request->setParam($this->filterParam, $collaborator->getId());
        } catch (RecordNotFoundException $e) {
            // User is not a collaborator and doesn't have admin access
            throw new AuthorizationException("You don't have permission to access these records.");
        } catch (DatastoreErrorException $e) {
            // Database error - fail closed
            throw new AuthorizationException("Unable to verify access permissions.");
        }
    }
}
