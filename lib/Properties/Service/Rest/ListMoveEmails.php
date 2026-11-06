<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * GET /move-emails: whether a store's move emails its collaborators as it
 * lands, as `emailCollaborators`, and the moved collaborators who are
 * active and have not set up a login, as `waiting`, each with when the
 * move email last went to them, if it has.
 */
class ListMoveEmails extends MoveEmailsRoute
{
    public function getResponse(Request $request): Response
    {
        try {
            return $this->response->setStatus(200)->setJson($this->state());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response->setError('Could not load the moved collaborators.', 500);

            return $this->response;
        }
    }

    public function getMethod(): string
    {
        return Method::Get;
    }
}
