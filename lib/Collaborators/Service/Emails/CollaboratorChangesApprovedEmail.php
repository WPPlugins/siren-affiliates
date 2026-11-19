<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Models\Program;

/**
 * Tells an existing collaborator that their request to join more was
 * approved, and names what the approval added: programs, and on Siren Cloud
 * the distributors and groups the form named.
 *
 * Its data is the collaborator's id, the ids the approval added as
 * `programIds`, `distributorIds` and `groupIds`, and the tenant claims of
 * the org. Anything deleted since is left out.
 *
 * @see \Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails Queues it.
 */
class CollaboratorChangesApprovedEmail extends ApplicationDecisionEmail
{
    public const KIND = 'collaborator_changes_approved';

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        $this->sameOrgClaims($data);
        $collaborator = $this->collaborator($data);

        return $this->renderDecision(
            SignupEmailTemplates::CHANGES_APPROVED,
            'Your Request Was Approved',
            $collaborator,
            function () use ($data, $collaborator): array {
                $programIds = Arr::cast((array) ($data['programIds'] ?? []), 'integer');
                /** @var Program[] $programs */
                $programs = $programIds === [] ? [] : $this->programs->findMultiple($programIds);
                $memberships = $this->memberships($this->events, $data);

                return [
                'collaborator' => $collaborator,
                'programs' => $this->programNames($programs),
                'distributors' => $memberships['distributors'],
                'groups' => $memberships['groups'],
                'signInUrl' => $this->links->signInUrl(),
                ];
            }
        );
    }
}
