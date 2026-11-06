<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Properties\Service\Services\MovedCollaboratorEmails;
use Siren\Properties\Service\Services\MoveEmailSetting;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * The routes at /move-emails: whether a store's move emails its
 * collaborators, and the move email the Collaborators screen sends.
 * Admin only.
 *
 * The path stands on its own, so no route with an id in it, such as
 * GET /collaborators/{id}, can take it.
 */
abstract class MoveEmailsRoute implements Controller, HasMiddleware
{
    public function __construct(
        protected Response $response,
        protected SessionAuthMiddleware $sessionAuth,
        protected AdminAuthMiddleware $requiresAdmin,
        protected MovedCollaboratorEmails $emails,
        protected MoveEmailSetting $setting,
        protected LoggerStrategy $logger,
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->sessionAuth, $this->requiresAdmin];
    }

    public function getEndpoint(): string
    {
        return '/move-emails';
    }

    /**
     * The setting, and the moved collaborators who wait for the email.
     *
     * @return array{emailCollaborators: bool, waiting: list<array{collaboratorId: int, emailedAt: ?string}>}
     */
    protected function state(): array
    {
        return [
            'emailCollaborators' => $this->setting->isOn(),
            'waiting' => array_map(static fn (array $row): array => [
                'collaboratorId' => $row['collaboratorId'],
                'emailedAt' => $row['emailedAt']?->format(DATE_ATOM),
            ], $this->emails->waiting()),
        ];
    }
}
