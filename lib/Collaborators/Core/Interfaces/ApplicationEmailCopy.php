<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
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
     * @param array{programIds?: list<int>, distributorIds?: list<int>, groupIds?: list<int>, applicationId?: int} $added For {@see SignupEmailTemplates::CHANGES_APPROVED}, what the approval adds, which the joined email the same approval raises names too. For {@see SignupEmailTemplates::APPROVED}, `programIds` holds the programs the approval gave, which its `programs` setting is judged on, and `applicationId` the application it decided ({@see decidedApplication()}). Empty for the declined email.
     */
    public function sends(string $template, Collaborator $collaborator, array $added = []): bool;

    /**
     * The id of the application this approval decided, asked with the event
     * that was heard, so the approved email's job can keep it. The email is
     * judged later on an event rebuilt from what the job kept, and an event
     * rebuilt after the decision can no longer find the application itself.
     * Null where the platform keeps no applications, or the approval decided
     * none.
     */
    public function decidedApplication(CollaboratorAccountReady $event): ?int;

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
     * A rule narrowed by trigger settings sends only for an applicant they
     * match. The three lists are what the applicant applied for. Null for all
     * three means the caller names none, and no setting is applied.
     *
     * @param list<string> $addresses
     * @param list<int>|null $programIds The programs the applicant applied to.
     * @param list<int>|null $distributorIds The distributors the signup also asks for.
     * @param list<int>|null $groupIds The collaborator groups it asks for.
     * @return list<string>
     */
    public function approvalRecipients(Collaborator $collaborator, array $addresses, ?array $programIds = null, ?array $distributorIds = null, ?array $groupIds = null): array;
}
