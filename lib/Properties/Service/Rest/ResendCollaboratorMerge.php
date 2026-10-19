<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
use Siren\Properties\Service\Services\CollaboratorMergeResender;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * POST /collaborators/{id}/merge/resend: an org admin sends the person a new
 * link to confirm that a store's record of them joins the collaborator they
 * already are. The link goes to that collaborator's address, so the admin
 * can prompt the person but can't confirm for them. Admin only.
 */
class ResendCollaboratorMerge implements Controller, HasMiddleware
{
    public function __construct(
        protected Response $response,
        protected CollaboratorMergeResender $resender,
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
            $this->references->forSubject(Collaborator::class, ['id' => $this->collaborators], ['id']),
        ];
    }

    public function getResponse(Request $request): Response
    {
        try {
            $outcome = $this->resender->resend((int) $request->getParam('id'));
        } catch (RecordNotFoundException $e) {
            throw new RestException('This collaborator waits for no merge.', [], 404);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to send the email.', [], 500);
        }

        if (!$outcome->wasSent()) {
            throw new RestException(\esc_html('Siren could not send the email: ' . (string) $outcome->getReason()), [], 502);
        }

        return $this->response->setJson(['sent' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/collaborators/{id}/merge/resend';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }
}
