<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Core\Services\SignupMembershipClaims;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * Announces what an existing collaborator joined when their request for
 * more programs, distributors or groups is approved
 * (`approve-collaborator-programs`), from the emailed link or because the
 * form approves existing collaborators.
 *
 * The request names only what was new to them when they asked, and the
 * listeners of the same approval add it, so the request is what they
 * joined. Each request is announced once: its moment,
 * `collaborator-joined:{collaborator}:{request}`, is recorded the first
 * time, so a second press of an approval link, or a second manager's link,
 * announces nothing. The request is the time its confirmation link was
 * signed, as the approved-for-more email keys it.
 *
 * The join names the form as its cause, as the holds the approval opens do.
 *
 * @see QueueApplicationDecisionEmails Emails the same approval.
 * @implements CanHandle<TokenActionSubmitted>
 */
class AnnounceJoinedOnApprovedRequest implements CanHandle
{
    public function __construct(
        protected CollaboratorJoins $joins,
        protected MomentLedger $moments
    ) {
    }

    public function handle(Event $event): void
    {
        if ($event->getStatus() >= 400) {
            return;
        }

        $payload = $event->getPayload();

        if (Arr::get($payload, 'action') !== 'approve-collaborator-programs') {
            return;
        }

        $collaboratorId = (int) ($payload['sub'] ?? 0);
        $programIds = array_values(array_filter(
            Arr::cast(Arr::wrap($payload['programs'] ?? []), 'integer'),
            static fn(int $id): bool => $id > 0
        ));
        $memberships = SignupMembershipClaims::fromClaims($payload);

        if ($collaboratorId <= 0 || ($programIds === [] && $memberships === [])) {
            return;
        }

        // An older link without the request is told apart by what it adds.
        $request = is_scalar($payload['request'] ?? null) && (string) $payload['request'] !== ''
            ? (string) $payload['request']
            : sha1((string) json_encode(['programIds' => $programIds] + $memberships));

        if (!$this->moments->first('collaborator-joined:' . $collaboratorId . ':' . $request)) {
            return;
        }

        $this->joins->announceGained(
            $collaboratorId,
            $programIds,
            $memberships['distributorIds'] ?? [],
            $memberships['groupIds'] ?? [],
            cause: MembershipCause::form()
        );
    }
}
