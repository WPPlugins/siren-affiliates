<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * The application emails as Siren writes them: always sent, with the fixed
 * wording. WordPress uses this. Siren Cloud binds the merchant's notification
 * settings over it.
 */
class FixedApplicationEmailCopy implements ApplicationEmailCopy
{
    public function sends(string $template, Collaborator $collaborator, array $added = []): bool
    {
        return true;
    }

    public function email(string $template, Collaborator $collaborator): ?ComposedEmail
    {
        return null;
    }

    public function decidedApplication(CollaboratorAccountReady $event): ?int
    {
        return null;
    }

    public function approvalEmail(Collaborator $collaborator, string $token, array $programIds, array $distributorIds, array $groupIds, string $recipient): ?ComposedEmail
    {
        return null;
    }

    public function approvalRecipients(Collaborator $collaborator, array $addresses, ?array $programIds = null, ?array $distributorIds = null, ?array $groupIds = null): array
    {
        return $addresses;
    }
}
