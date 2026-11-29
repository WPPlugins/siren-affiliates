<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorApplicationDeclined;
use Siren\Collaborators\Core\Events\CollaboratorApplicationLookup;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Announces the decision on an application, once, whichever path made it.
 *
 * An application is approved when a collaborator waiting on it becomes
 * `active`, and declined when they become `rejected`. The emailed approval
 * link, the dashboard's single edit and bulk actions, the collaborator
 * page's Applications card, approval on signup and the REST API all change
 * the status in their own way. Each one hands this service the collaborator
 * as they stood before the change, and this service reads them again and
 * raises the event for what changed:
 *
 * - {@see CollaboratorAccountReady} when a collaborator who was
 *   `unvalidated`, `pending` or `rejected` is now `active`, and they applied.
 * - {@see CollaboratorApplicationDeclined} when a collaborator who was
 *   `unvalidated` or `pending` is now `rejected`, and they applied.
 *
 * Someone the org created itself hears nothing either way, since there was
 * no application to decide. The approval actions, the emailed link, the
 * Applications card and approval on signup, only ever approve an applicant,
 * so {@see approve()} does not ask.
 *
 * The event carries the record after the change. A second press of an
 * approval, or a bulk approval that takes in someone already active, finds
 * no change and raises nothing, so the approved email and webhook go out
 * once. Their listeners queue the emails as jobs, so on Siren Cloud they are
 * saved in the same unit of work as the status change.
 */
class ApplicationDecisions
{
    /** The statuses an approval moves a collaborator out of. */
    public const APPROVABLE = ['unvalidated', 'pending', 'rejected'];

    /** The statuses of an application still waiting for a decision. */
    public const AWAITING = ['unvalidated', 'pending'];

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected EventStrategy $events
    ) {
    }

    /**
     * Makes the collaborator active and announces the approval. A
     * collaborator who is already active is left alone, and nothing is
     * announced.
     *
     * @param list<int>|null $programIds The programs the approval gave, when the caller knows them.
     * @param int|null $applicationId The application the approval decides, when the caller knows it. It rides on {@see CollaboratorAccountReady::$applicationId}.
     * @return Collaborator The collaborator after the approval.
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function approve(int $collaboratorId, ?array $programIds = null, ?int $applicationId = null): Collaborator
    {
        $before = $this->find($collaboratorId);

        if ($before->getStatus() === 'active') {
            return $before;
        }

        $this->collaborators->update($collaboratorId, ['status' => 'active']);

        return $this->announce($before, true, $programIds, $applicationId) ?? $this->find($collaboratorId);
    }

    /**
     * Announces what a status change decided, given the collaborator as
     * they stood before it. Returns the collaborator after the change, or
     * null when they can no longer be read.
     *
     * @param bool $applicant Whether the caller knows the collaborator applied, so nobody is asked.
     * @param list<int>|null $programIds The programs the approval gave, when the caller knows them. They ride on {@see CollaboratorAccountReady} (RB2-6).
     * @param int|null $applicationId The application decided, when the caller knows it. It rides on the event raised, approval or decline.
     * @throws DatastoreErrorException
     */
    public function announce(Collaborator $before, bool $applicant = false, ?array $programIds = null, ?int $applicationId = null): ?Collaborator
    {
        try {
            $after = $this->find($before->getId());
        } catch (RecordNotFoundException $e) {
            return null;
        }

        $was = (string) $before->getStatus();
        $now = (string) $after->getStatus();

        if ($now === 'active' && in_array($was, self::APPROVABLE, true) && ($applicant || $this->applied($after))) {
            $this->events->broadcast(new CollaboratorAccountReady($after, null, $programIds, applicationId: $applicationId));
        } elseif ($now === 'rejected' && in_array($was, self::AWAITING, true) && ($applicant || $this->applied($after))) {
            $this->events->broadcast(new CollaboratorApplicationDeclined($after, applicationId: $applicationId));
        }

        return $after;
    }

    /**
     * Whether the collaborator applied, as opposed to being created by the org.
     */
    protected function applied(Collaborator $collaborator): bool
    {
        $lookup = new CollaboratorApplicationLookup($collaborator->getId());
        $this->events->broadcast($lookup);

        return $lookup->hasApplied();
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function find(int $collaboratorId): Collaborator
    {
        $collaborator = $this->collaborators->find($collaboratorId);

        if (!$collaborator instanceof Collaborator) {
            throw new RecordNotFoundException('No collaborator with that id.');
        }

        return $collaborator;
    }
}
