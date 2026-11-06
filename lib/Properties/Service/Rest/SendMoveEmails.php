<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * POST /move-emails { collaboratorIds: number[], again?: boolean }: sends the
 * move email to each of these collaborators who waits for it, because the
 * merchant asked. Someone who had it gets it only with `again`. Someone the
 * move didn't bring, who isn't active, or who has a login gets nothing.
 *
 * Answers with the ids it emailed as `sent`, and every other id with the
 * reason as `notSent`.
 */
class SendMoveEmails extends MoveEmailsRoute
{
    /** The most collaborators one request emails. */
    public const MAX_IDS = 1000;

    public function getResponse(Request $request): Response
    {
        $raw = $request->getParam('collaboratorIds');

        if (!is_array($raw) || $raw === []) {
            $this->response->setError('collaboratorIds must be a list of collaborator ids.', 400);
            return $this->response;
        }

        if (count($raw) > self::MAX_IDS) {
            $this->response->setError('Send the move email to at most ' . self::MAX_IDS . ' collaborators at a time.', 400);
            return $this->response;
        }

        $ids = [];

        foreach ($raw as $value) {
            if (!is_numeric($value) || (int) $value <= 0) {
                $this->response->setError('Each collaborator id must be a positive integer.', 400);
                return $this->response;
            }

            $ids[] = (int) $value;
        }

        try {
            $outcomes = $this->emails->sendOnRequest($ids, $request->getParam('again') === true);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response->setError('Could not send the move email.', 500);

            return $this->response;
        }

        $sent = [];
        $notSent = [];

        foreach ($outcomes as $id => $outcome) {
            if ($outcome->wasSent()) {
                $sent[] = $id;
            } else {
                $notSent[] = ['collaboratorId' => $id, 'reason' => (string) $outcome->getReason()];
            }
        }

        return $this->response->setStatus(200)->setJson(['sent' => $sent, 'notSent' => $notSent]);
    }

    public function getMethod(): string
    {
        return Method::Post;
    }
}
