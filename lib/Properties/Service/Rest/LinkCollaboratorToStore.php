<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Properties\Core\Models\StoreCollaborator;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * PUT /collaborators/{id}/stores/{propertyId}: an org admin makes a
 * collaborator one of a connected store's own, so the store can see them,
 * enroll them in its programs and spend their store credit at checkout.
 * Linking them again changes nothing. Admin only.
 */
class LinkCollaboratorToStore implements Controller, HasMiddleware
{
    public function __construct(
        protected Response $response,
        protected ConnectedSiteOwnership $ownership,
        protected PropertyService $properties,
        protected SessionAuthMiddleware $sessionAuth,
        protected AdminAuthMiddleware $requiresAdmin,
        protected ReferencedRecordsMiddlewareFactory $references,
        protected CollaboratorDatastore $collaborators,
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->sessionAuth,
            $this->requiresAdmin,
            // The collaborator must exist in the caller's organization.
            $this->references->forSubject(Collaborator::class, ['id' => $this->collaborators], ['id']),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $collaboratorId = (int) $request->getParam('id');
        $propertyId = (int) $request->getParam('propertyId');

        try {
            if ($propertyId < 1 || !$this->properties->belongsToCurrentOrg($propertyId)) {
                throw new RestException('Store not found.', [], 404);
            }

            $this->ownership->markCollaborator($propertyId, $collaboratorId, StoreCollaborator::SOURCE_DASHBOARD);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to change the collaborator\'s stores.', [], 500);
        }

        return $this->response->setJson(['collaboratorId' => $collaboratorId, 'propertyId' => $propertyId, 'linked' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/collaborators/{id}/stores/{propertyId}';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }
}
