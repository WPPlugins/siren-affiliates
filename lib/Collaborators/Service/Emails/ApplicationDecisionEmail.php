<?php

namespace Siren\Collaborators\Service\Emails;

use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorMembershipsNaming;
use Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy;
use Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks;
use Siren\Collaborators\Core\Interfaces\RechecksApplicationEmails;
use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Models\ComposedEmail;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * What the emails that tell an applicant the decision share: the
 * collaborator, the names of the programs, distributors and groups the
 * decision is about, and the platform's account links.
 *
 * They carry no signed link of their own, but they still check that the job
 * runs for the org that queued it, as every signup email does.
 *
 * The approved and declined emails come whole from the platform's
 * {@see ApplicationEmailCopy} when it renders them in a layout of its own,
 * as Siren Cloud does. Every try asks the copy again whether the email
 * still goes, and one switched off since it was queued ends its job
 * without sending. When the copy cannot read the answer, the try fails and
 * runs again later, and nothing is sent on a guess.
 */
abstract class ApplicationDecisionEmail extends SignupEmailComposer
{
    /** How many programs an email reads, so a collaborator in many still gets a short list. */
    protected const LISTED = 25;

    public function __construct(
        CollaboratorDatastore $collaborators,
        JwtService $jwt,
        CanRender $canRender,
        SignupEmailTemplates $templates,
        SignupEmailEnvelope $envelope,
        SignupFormTenantBinding $tenantBinding,
        protected ProgramDatastore $programs,
        protected EventStrategy $events,
        protected CollaboratorAccountLinks $links,
        protected ApplicationEmailCopy $copy
    ) {
        parent::__construct($collaborators, $jwt, $canRender, $templates, $envelope, $tenantBinding);
    }

    /**
     * Renders a decision email: the platform's own when it has one, else the
     * template with the fixed wording.
     *
     * @param string $template {@see \Siren\Collaborators\Core\Interfaces\SignupEmailTemplates::APPROVED} or DECLINED.
     * @param callable(): array<string, mixed> $variables The template's variables, read only when the template renders.
     * @param array{programIds?: list<int>, applicationId?: int} $added What the job kept from queue time, such as the programs an approval gave and the application it decided.
     * @throws DatastoreErrorException When a value could not be read, so the email job tries again.
     * @throws EmailNoLongerWantedException When the email was switched off since it was queued.
     * @throws RetryableJobException When the copy could not read whether the email still goes.
     */
    protected function renderDecision(string $template, string $subject, Collaborator $collaborator, callable $variables, array $added = []): ComposedEmail
    {
        // Asked again on every try, before anything renders. The copy cannot
        // tell the merchant's switch from the collaborator's own.
        if (!$this->stillSends($template, $collaborator, $added)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a fixed reason code, which the email job executor catches to drop the send. Never echoed.
            throw new EmailNoLongerWantedException(EmailNoLongerWantedException::EMAIL_SWITCHED_OFF);
        }

        return $this->copy->email($template, $collaborator)
            ?? $this->render($template, $subject, $collaborator, $variables());
    }

    /**
     * The copy's answer as the job sends. A copy that can recheck
     * ({@see RechecksApplicationEmails}) answers without guessing, and a
     * value it cannot read fails the try so the job runs again later. Any
     * other copy answers as it did at queue time.
     *
     * @param array{programIds?: list<int>, applicationId?: int} $added What the job kept from queue time.
     * @throws RetryableJobException When the copy could not read the answer.
     */
    protected function stillSends(string $template, Collaborator $collaborator, array $added = []): bool
    {
        if (!$this->copy instanceof RechecksApplicationEmails) {
            return $this->copy->sends($template, $collaborator, $added);
        }

        try {
            return $this->copy->stillSends($template, $collaborator, $added);
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html('Could not read whether the email still goes, so it was not sent and will be tried again: ' . $e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * The names of every program, distributor and group the collaborator is
     * in now.
     *
     * @return array{programs: list<string>, distributors: list<string>, groups: list<string>}
     * @throws DatastoreErrorException
     */
    protected function heldMemberships(Collaborator $collaborator): array
    {
        $held = new CollaboratorMembershipsNaming($collaborator->getId());
        $this->events->broadcast($held);

        return [
            'programs' => $this->programNames($this->programs->getCollaboratorPrograms($collaborator->getId(), self::LISTED)),
            'distributors' => $held->getNames(CollaboratorMembershipsNaming::DISTRIBUTORS),
            'groups' => $held->getNames(CollaboratorMembershipsNaming::GROUPS),
        ];
    }

    /**
     * @param Program[] $programs
     * @return list<string>
     */
    protected function programNames(array $programs): array
    {
        $names = [];

        foreach ($programs as $program) {
            $name = trim((string) $program->getName());

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }
}
