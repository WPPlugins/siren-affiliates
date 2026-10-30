<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\ApplicationEmailText;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * Whether the application emails go out, who to, and the words the merchant
 * wrote for them, on this platform: the approval request to managers, and
 * the approved and declined emails to the applicant.
 *
 * They are shared code with fixed wording. Siren Cloud makes each one a
 * merchant's notification: a merchant can switch it off and write its
 * subject and words, and a reader can switch it off for themselves. The
 * approved and declined emails render in Cloud's notification layout. The
 * approval request keeps its own frame, since it carries the approval link.
 * The approved-for-more email goes unless the joined email stands in for
 * it, since one approval raises both. WordPress keeps the fixed wording and
 * always sends.
 *
 * @see \Siren\Collaborators\Service\Emails\ApplicationDecisionEmail
 * @see \Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails
 */
interface ApplicationEmailCopy
{
    /**
     * Whether the email should go to this collaborator at all.
     *
     * @param string $template {@see SignupEmailTemplates::APPROVED}, {@see SignupEmailTemplates::DECLINED} or {@see SignupEmailTemplates::CHANGES_APPROVED}.
     */
    public function sends(string $template, Collaborator $collaborator): bool;

    /**
     * The subject and opening the merchant wrote, filled for this
     * collaborator, or null to keep the fixed wording.
     *
     * @param string $template {@see SignupEmailTemplates::APPROVE_NEW}, {@see SignupEmailTemplates::APPROVED} or {@see SignupEmailTemplates::DECLINED}.
     */
    public function text(string $template, Collaborator $collaborator): ?ApplicationEmailText;

    /**
     * The whole email in the platform's own layout, or null to render the
     * shared template.
     *
     * @param string $template {@see SignupEmailTemplates::APPROVED} or {@see SignupEmailTemplates::DECLINED}.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a value could not be read, so the email job tries again.
     */
    public function email(string $template, Collaborator $collaborator): ?ComposedEmail;

    /**
     * The managers the approval request for this applicant goes to, from
     * the managers who may approve. None when the platform has the request
     * switched off, and never one who switched it off for themselves.
     *
     * @param list<string> $addresses
     * @return list<string>
     */
    public function approvalRecipients(Collaborator $collaborator, array $addresses): array;
}
