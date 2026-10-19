<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Says who a signup email is from and where a reply goes, on this platform.
 *
 * The listeners that send the four signup emails are shared code. A WordPress
 * site sends them from its own address, so the reader already knows which
 * business wrote. Siren Cloud sends every organization's mail from one
 * platform mailbox, so there the subject and the body have to name the
 * business, and a reply has to reach a person at it.
 *
 * Each method receives the template name, one of the
 * {@see SignupEmailTemplates} constants, so a platform can treat the
 * applicant's emails and the manager's emails differently.
 *
 * @see \Siren\Collaborators\Service\Listeners\CompleteCollaboratorSubmission
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator
 * @see \Siren\Programs\Service\Listeners\SubmitCollaboratorProgramChangeRequest
 */
interface SignupEmailEnvelope
{
    /**
     * The subject line for the email.
     *
     * @param string $template One of the {@see SignupEmailTemplates} constants.
     * @param string $subject The subject the shared listener would use.
     */
    public function subject(string $template, string $subject): string;

    /**
     * Headers to send with the email beyond its content type, as a
     * header => value map, such as a Reply-To.
     *
     * @param string $template One of the {@see SignupEmailTemplates} constants.
     * @param Collaborator $collaborator The applicant the email is about.
     * @return array<string, string>
     */
    public function headers(string $template, Collaborator $collaborator): array;

    /**
     * Variables the template receives in addition to the listener's own,
     * such as `orgName`. A template that does not use one ignores it.
     *
     * @param string $template One of the {@see SignupEmailTemplates} constants.
     * @return array<string, mixed>
     */
    public function variables(string $template): array;
}
