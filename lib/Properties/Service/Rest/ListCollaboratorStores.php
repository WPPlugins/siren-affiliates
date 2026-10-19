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
 * GET /collaborators/{id}/stores: the connected stores a collaborator belongs
 * to, and how each association came about (`signup`, `migration` or
 * `dashboard`).
 *
 * A store works only with its own collaborators. Admin only, like the rest
 * of the org's structure.
 */
class ListCollaboratorStores implements Controller, HasMiddleware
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
        try {
            $stores = [];

            foreach ($this->ownership->storesOf((int) $request->getParam('id')) as $row) {
                if (!$this->properties->belongsToCurrentOrg($row->getPropertyId())) {
                    continue;
                }

                $stores[] = [
                    'propertyId' => $row->getPropertyId(),
                    'source' => $row->getSource(),
                    'dateCreated' => $row->getCreatedDate()->format(DATE_ATOM),
                    // A store's record that waits for the person to confirm
                    // it joins this collaborator, and the address it came with.
                    'mergeInto' => $row->getMergeInto(),
                    'email' => $row->getEmail(),
                ];
            }
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to read the collaborator\'s stores.', [], 500);
        }

        return $this->response->setJson(['stores' => $stores])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/collaborators/{id}/stores';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }
}
