<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * PUT /move-emails { emailCollaborators: boolean }: turns "Email my
 * collaborators about the move" on or off. Off, a store's move sends its
 * collaborators nothing, and the merchant sends the move email from the
 * Collaborators screen when they are ready. Answers as GET does.
 */
class UpdateMoveEmailSetting extends MoveEmailsRoute
{
    public function getResponse(Request $request): Response
    {
        $on = $request->getParam('emailCollaborators');

        if (!is_bool($on)) {
            $this->response->setError('emailCollaborators must be true or false.', 400);
            return $this->response;
        }

        try {
            $this->setting->set($on);

            return $this->response->setStatus(200)->setJson($this->state());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response->setError('Could not save the setting.', 500);

            return $this->response;
        }
    }

    public function getMethod(): string
    {
        return Method::Put;
    }
}
