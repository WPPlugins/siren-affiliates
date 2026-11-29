<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * An {@see ApplicationEmailCopy} whose answers the email job can ask again
 * when it sends, rather than only when it queues.
 *
 * The two differ in one way. At queue time a value that cannot be read
 * leaves the email going, since the decision it reports stands. At send
 * time the same fault throws, so the job tries again later and never sends
 * on a guess to someone who may have switched the email off. Siren Cloud's
 * copy does both. WordPress's fixed copy always sends and needs neither.
 *
 * @see \Siren\Collaborators\Service\Emails\ApplicationDecisionEmail
 * @see \Siren\Collaborators\Service\Emails\NewCollaboratorApprovalEmail
 */
interface RechecksApplicationEmails
{
    /**
     * Whether the email still goes to this collaborator, as
     * {@see ApplicationEmailCopy::sends()} answers it.
     *
     * @param string $template {@see SignupEmailTemplates::APPROVED}, {@see SignupEmailTemplates::DECLINED} or {@see SignupEmailTemplates::CHANGES_APPROVED}.
     * @param array{programIds?: list<int>, distributorIds?: list<int>, groupIds?: list<int>, applicationId?: int} $added What the job kept from queue time, as {@see ApplicationEmailCopy::sends()} takes it.
     * @throws DatastoreErrorException When a value could not be read.
     */
    public function stillSends(string $template, Collaborator $collaborator, array $added = []): bool;

    /**
     * The managers the approval request still goes to, as
     * {@see ApplicationEmailCopy::approvalRecipients()} answers it.
     *
     * @param list<string> $addresses
     * @param list<int>|null $programIds What the applicant applied for, kept with the job. Null for all three applies no setting.
     * @param list<int>|null $distributorIds
     * @param list<int>|null $groupIds
     * @return list<string>
     * @throws DatastoreErrorException When a value could not be read.
     */
    public function stillApprovalRecipients(Collaborator $collaborator, array $addresses, ?array $programIds = null, ?array $distributorIds = null, ?array $groupIds = null): array;
}
