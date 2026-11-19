<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * Whether the application emails go out, who to, and whether the platform
 * writes them itself: the approval request to managers, and the approved and
 * declined emails to the applicant.
 *
 * They are shared code with fixed wording. Siren Cloud makes each one a
 * merchant's notification: a merchant can switch it off and write every word
 * of it, and a reader can switch it off for themselves. Each renders in
 * Cloud's notification layout. The approved-for-more email goes unless the
 * joined email stands in for it, since one approval raises both. WordPress
 * keeps the fixed wording and always sends.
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
     * The whole email in the platform's own layout, or null to render the
     * shared template.
     *
     * @param string $template {@see SignupEmailTemplates::APPROVED} or {@see SignupEmailTemplates::DECLINED}.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a value could not be read, so the email job tries again.
     */
    public function email(string $template, Collaborator $collaborator): ?ComposedEmail;

    /**
     * The whole approval request in the platform's own layout, or null to
     * render the shared template. The caller adds the signup headers, and
     * keeps any the copy returns that it does not set itself, such as the
     * recipient's unsubscribe headers.
     *
     * @param string $token The approval token, signed for the manager it goes to.
     * @param list<int> $programIds The programs the applicant applied to.
     * @param list<int> $distributorIds The distributors the signup also asks for.
     * @param list<int> $groupIds The collaborator groups it asks for.
     * @param string $recipient The manager's address the request goes to.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a value could not be read, so the email job tries again.
     */
    public function approvalEmail(Collaborator $collaborator, string $token, array $programIds, array $distributorIds, array $groupIds, string $recipient): ?ComposedEmail;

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
