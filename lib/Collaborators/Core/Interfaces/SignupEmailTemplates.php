<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * Says where this platform keeps the emails the collaborator signup flow sends.
 *
 * Seven emails belong to the flow: the applicant's confirmation for a new
 * account, the existing collaborator's confirmation for a program change, the
 * manager's approval request for each of those, and the decision the
 * applicant hears: approved, declined, or approved for more. The listeners that send
 * them are shared code, so they ask this interface for the template and hand
 * it to the platform's renderer.
 *
 * WordPress keeps the templates in the Lite module, where they build their
 * links from the site's home URL. The hosted app keeps its own copies, which
 * link to its application screens. Each template receives the same variables
 * on every platform, so the listeners never know which one they are rendering.
 *
 * @see \Siren\Collaborators\Service\Listeners\CompleteCollaboratorSubmission
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator
 * @see \Siren\Programs\Service\Listeners\SubmitCollaboratorProgramChangeRequest
 */
interface SignupEmailTemplates
{
    /** The applicant confirms a new collaborator account. Receives `payload`, `jwt` and `collaborator`. */
    public const VALIDATE_NEW = 'validate-new-collaborator-submission';

    /** An existing collaborator confirms a program change. Receives `payload`, `jwt` and `collaborator`. */
    public const VALIDATE_EXISTING = 'validate-existing-collaborator-submission';

    /** A manager approves a new collaborator. Receives `token`, `collaborator` and `programs`. */
    public const APPROVE_NEW = 'approve-new-collaborator';

    /** A manager approves an existing collaborator's new programs. Receives `token`, `collaborator` and `newPrograms`. */
    public const APPROVE_CHANGES = 'approve-collaborator-changes';

    /**
     * An applicant was approved. Receives `collaborator`, `programs`,
     * `distributors` and `groups` (names), `setupUrl` and `signInUrl`.
     */
    public const APPROVED = 'collaborator-approved';

    /**
     * An applicant was declined. Receives `collaborator`, and the names of
     * the `programs`, `distributors` and `groups` they applied to.
     */
    public const DECLINED = 'collaborator-declined';

    /**
     * An existing collaborator's request to join more was approved.
     * Receives `collaborator`, and the names of the `programs`,
     * `distributors` and `groups` the approval added, and `signInUrl`.
     */
    public const CHANGES_APPROVED = 'collaborator-changes-approved';

    /**
     * The path the platform's renderer accepts for the named template.
     *
     * @param string $template One of this interface's constants.
     */
    public function getPath(string $template): string;
}
