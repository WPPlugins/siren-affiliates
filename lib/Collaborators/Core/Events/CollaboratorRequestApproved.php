<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * An active collaborator's request for more, sent through an application
 * form and approved: the application approved is the one that request sent.
 * Siren Cloud raises it once, when it records the request's application as
 * approved, from the emailed link or the Applications card.
 *
 * The person is active already, so their approval was announced long ago
 * and is not announced again. {@see CollaboratorAccountReady} is never
 * raised for a request, and no rule trigger lists this event, so the rule
 * trigger dispatch never hands it to a notification rule or a portal
 * notice, and no email, note or webhook listens to it. What the approval
 * adds is announced as a join, as before. The enroller engine listens to
 * it, where it runs, so enrollers on "Approved" act on the application, as
 * they act on a form sign-up approved on its own
 * ({@see CollaboratorApprovedOnSignup}).
 *
 * WordPress keeps no applications, so it never raises this.
 */
final class CollaboratorRequestApproved implements Event
{
    /**
     * @param int $applicationId The application the request sent, now approved.
     * @param list<int> $programIds The programs the approval adds, new to the person when they asked.
     * @param string $request The request, as its approval link names it.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly int $applicationId,
        public readonly array $programIds,
        public readonly string $request
    ) {
    }

    /**
     * Names this happening. A request is approved once, so the person and
     * the request name it, and a redelivery is the same happening.
     */
    public function happeningId(): string
    {
        return 'request:' . $this->collaborator->getId() . ':' . $this->request;
    }

    public static function getId(): string
    {
        return 'collaborator_request_approved';
    }
}
