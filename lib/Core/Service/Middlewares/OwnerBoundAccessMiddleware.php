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

/**
 * Middleware that allows access to single-resource endpoints for resource owners.
 *
 * This middleware grants access if:
 * 1. The user is an admin (has the standard capability for the action), OR
 * 2. The user is a collaborator requesting their own data (resource ID matches their collaborator ID)
 *
 * Intended for use on endpoints like GET/PUT /collaborators/{id} where collaborators
 * should be able to access their own records without full admin capabilities.
 *
 * Usage in controller middleware:
 * ```php
 * new OwnerBoundAccessMiddleware(
 *     collaboratorDatastore: $this->collaboratorDatastore,
 *     resourceIdParam: 'id',
 *     allowedActions: [ActionTypes::Read, ActionTypes::Update]
 * )
 * ```
 *
 * @see \Siren\Collaborators\Service\Rest\GetCollaboratorById Example usage
 */
class OwnerBoundAccessMiddleware implements Middleware
{
    protected CollaboratorDatastore $collaboratorDatastore;

    /**
     * The request parameter containing the resource ID.
     */
    protected string $resourceIdParam;

    /**
     * Actions that owners are allowed to perform on their own resources.
     *
     * @var string[]
     */
    protected array $allowedActions;

    /**
     * @param CollaboratorDatastore $collaboratorDatastore Datastore for resolving user-to-collaborator mapping
     * @param string $resourceIdParam The request parameter name containing the resource ID (default: 'id')
     * @param string[] $allowedActions Actions that owners can perform (default: Read only)
     */
    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        string $resourceIdParam = 'id',
        array $allowedActions = [ActionTypes::Read]
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->resourceIdParam = $resourceIdParam;
        $this->allowedActions = $allowedActions;
    }

    /**
     * Process the request and verify ownership.
     *
     * This middleware should run AFTER the standard auth middleware. It provides
     * a secondary authorization path for resource owners who may not have full
     * admin capabilities.
     *
     * @param Request $request
     * @return void
     * @throws AuthorizationException If the user doesn't own the resource and lacks admin access
     */
    public function process(Request $request): void
    {
        $user = $request->getUser();

        if (!$user) {
            throw new AuthorizationException("Authentication required.");
        }

        // Check if user already has admin-level access via capabilities
        // If so, no need to check ownership
        foreach ($this->allowedActions as $action) {
            if ($user->canDoAction(new Action($action, Collaborator::class))) {
                return; // User has capability, allow access
            }
        }

        // User doesn't have admin capability - check if they own the resource
        $resourceId = $request->getParam($this->resourceIdParam);

        if (!$resourceId) {
            throw new AuthorizationException("Resource ID not provided.");
        }

        try {
            $collaborator = $this->collaboratorDatastore->getCollaboratorFromUserId($user->getId());

            // Check if the requested resource ID matches the user's collaborator ID
            if ((int)$collaborator->getId() === (int)$resourceId) {
                return; // User owns this resource, allow access
            }
        } catch (RecordNotFoundException $e) {
            // User is not a collaborator
        } catch (DatastoreErrorException $e) {
            // Database error - fail closed
        }

        throw new AuthorizationException("You don't have permission to access this resource.");
    }
}
