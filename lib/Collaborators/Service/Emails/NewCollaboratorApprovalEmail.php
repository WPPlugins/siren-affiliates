<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\RechecksApplicationEmails;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * "Action Required: New Collaborator", which asks a program manager to
 * approve someone who confirmed their application.
 *
 * Its data is the collaborator's id, the ids of the programs they applied
 * to, and the tenant claims of the org they applied to. The approval link is
 * signed when the email is sent and names the manager it goes to.
 *
 * A signup from a Siren Cloud application form also names the application
 * it recorded, as `applicationId`, and the link names it, so approving
 * decides that application.
 *
 * A signup from a Siren Cloud application form also names distributors and
 * collaborator groups, as `distributorIds` and `groupIds`. The link carries
 * them, and the email lists them by name.
 *
 * On Siren Cloud it is the merchant's applied email to admins, rendered
 * whole from their template ({@see ApplicationEmailCopy::approvalEmail()}),
 * with the approval link filled in for the manager it goes to.
 *
 * Every try asks the copy again whether the request still goes to this
 * manager, and one who switched it off since it was queued gets nothing.
 * When the copy cannot read the answer, the try fails and runs again later,
 * and nothing is sent on a guess.
 *
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator Queues it.
 */
class NewCollaboratorApprovalEmail extends SignupEmailComposer
{
    public const KIND = 'collaborator_approval';

    public function __construct(
        CollaboratorDatastore $collaborators,
        JwtService $jwt,
        CanRender $canRender,
        SignupEmailTemplates $templates,
        SignupEmailEnvelope $envelope,
        SignupFormTenantBinding $tenantBinding,
        protected ProgramDatastore $programs,
        protected EventStrategy $events,
        protected ApplicationEmailCopy $copy
    ) {
        parent::__construct($collaborators, $jwt, $canRender, $templates, $envelope, $tenantBinding);
    }

    public static function getKind(): string
    {
        return self::KIND;
    }

    public function compose(string $recipient, array $data): ComposedEmail
    {
        // The org comes first, as in every signup email, so a job under
        // another org fails rather than reading that org's recipients.
        $this->sameOrgClaims($data);
        $collaborator = $this->collaborator($data);

        // Asked again on every try, before anything is signed or rendered.
        // The copy cannot tell the merchant's switch from the admin's own.
        if (!$this->stillWantedBy($collaborator, $recipient, $data)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a fixed reason code, which the email job executor catches to drop the send. Never echoed.
            throw new EmailNoLongerWantedException(EmailNoLongerWantedException::EMAIL_SWITCHED_OFF);
        }

        /** @var Program[] $programs */
        $programs = $this->programs->findMultiple(Arr::cast((array) ($data['programIds'] ?? []), 'integer'));
        $programIds = array_map(static fn(Program $program): int => (int) $program->getId(), array_values($programs));

        $memberships = $this->memberships($this->events, $data);

        $token = $this->jwt->encodeJwt(
            SignupMembershipClaims::onLinkApplication(
                SignupMembershipClaims::onLink(
                    $this->linkBuilder($data)
                        ->setSubject((string) $collaborator->getId())
                        ->set('action', 'approve-new-collaborator')
                        ->set('programs', $programIds),
                    ['distributorIds' => $memberships['distributorIds'], 'groupIds' => $memberships['groupIds']]
                ),
                SignupMembershipClaims::applicationOf($data)
            )
                ->setIssuer($recipient)
                ->build()
        );

        $own = $this->copy->approvalEmail($collaborator, $token, $programIds, $memberships['distributorIds'], $memberships['groupIds'], $recipient);

        if ($own !== null) {
            return new ComposedEmail(
                $own->subject,
                $own->body,
                $this->withCopyHeaders($this->headers(SignupEmailTemplates::APPROVE_NEW, $collaborator), $own->headers),
                $own->text
            );
        }

        return $this->render(SignupEmailTemplates::APPROVE_NEW, 'Action Required: New Collaborator', $collaborator, [
            'token' => $token,
            'collaborator' => $collaborator,
            'programs' => $programs,
            'distributors' => $memberships['distributors'],
            'groups' => $memberships['groups'],
        ]);
    }

    /**
     * The envelope's headers, then each header the copy gives whose name the
     * envelope does not already set, such as the admin's own unsubscribe
     * pair. Names compare in any case, so the envelope's Content-Type and
     * Reply-To are never set twice. A copy line with no name is dropped.
     *
     * @param list<string> $envelope
     * @param list<string> $copy
     * @return list<string>
     */
    protected function withCopyHeaders(array $envelope, array $copy): array
    {
        $taken = [];

        foreach ($envelope as $line) {
            $taken[$this->headerName($line)] = true;
        }

        $headers = $envelope;

        foreach ($copy as $line) {
            $name = $this->headerName($line);

            if ($name !== '' && !isset($taken[$name])) {
                $headers[] = $line;
            }
        }

        return $headers;
    }

    /**
     * A header line's name in lower case, or an empty string when the line
     * has no colon or nothing before it.
     */
    protected function headerName(string $line): string
    {
        $colon = strpos($line, ':');

        return $colon === false ? '' : strtolower(trim(substr($line, 0, $colon)));
    }

    /**
     * Whether the approval request still goes to this one manager, by the
     * copy's own answer for them. The address is compared without regard to
     * case or surrounding space. A copy that can recheck
     * ({@see RechecksApplicationEmails}) answers without guessing, and a
     * value it cannot read fails the try so the job runs again later.
     *
     * The applicant's programs, distributors and groups come from the job's
     * data, kept at queue time, so the recheck judges the rule's settings on
     * what the queue judged them on (RB2-6).
     *
     * @param array<string, mixed> $data The job's data.
     * @throws RetryableJobException When the copy could not read the answer.
     */
    protected function stillWantedBy(Collaborator $collaborator, string $recipient, array $data = []): bool
    {
        $ids = static fn(string $key): array => array_values(array_map('intval', (array) ($data[$key] ?? [])));

        $wanted = strtolower(trim($recipient));

        try {
            $addresses = $this->copy instanceof RechecksApplicationEmails
                ? $this->copy->stillApprovalRecipients($collaborator, [$recipient], $ids('programIds'), $ids('distributorIds'), $ids('groupIds'))
                : $this->copy->approvalRecipients($collaborator, [$recipient], $ids('programIds'), $ids('distributorIds'), $ids('groupIds'));
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html('Could not read whether the approval request still goes to this manager, so it was not sent and will be tried again: ' . $e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        foreach ($addresses as $address) {
            if (strtolower(trim($address)) === $wanted) {
                return true;
            }
        }

        return false;
    }
}
