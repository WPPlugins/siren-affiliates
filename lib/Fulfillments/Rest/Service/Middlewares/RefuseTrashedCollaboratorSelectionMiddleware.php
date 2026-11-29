<?php

namespace Siren\Fulfillments\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Fulfillments\Core\Services\NotPaidUntilActive;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Refuses a fulfillment selection in which no obligation's collaborator may
 * be paid now: each is in the trash, no longer exists, or is on their way in
 * and isn't active yet.
 *
 * Generation leaves those obligations out, so such a selection creates
 * nothing. Without this the admin was told only that nothing was created, or
 * that nothing selected could be paid, with no reason. So the answer says
 * why and lists each obligation with its reason: `collaborator_trashed` for
 * the trash, where the way forward is to restore the collaborator, and
 * `collaborator_not_yet_active` for a person on their way in, who is paid
 * once they are active, and `collaborator_never_active` for a person turned
 * away before they were ever active, whose rewards are cancelled.
 *
 * It looks at who the obligations belong to and not at their status. A
 * collaborator who may not be paid now is paid nothing whatever status their
 * obligations hold, so the refusal is true for all of them, and this class
 * does not need to know which statuses generation pays.
 *
 * A selection that also holds an obligation of a collaborator who may be paid
 * is passed on. Generation then pays what it can and leaves the rest out.
 *
 * @see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService::generate()
 * @see CollaboratorAvailabilityService::mayBePaidNow()
 */
class RefuseTrashedCollaboratorSelectionMiddleware implements Middleware
{
    /** The reason given for each obligation of a collaborator in the trash. */
    public const REASON = 'collaborator_trashed';

    /** The reason given for each obligation of a collaborator who isn't active yet. */
    public const REASON_NOT_YET_ACTIVE = 'collaborator_not_yet_active';

    /** The reason given for each obligation of a collaborator turned away before they were ever active. */
    public const REASON_NEVER_ACTIVE = 'collaborator_never_active';

    public function __construct(
        protected ObligationDatastore $obligations,
        protected CollaboratorAvailabilityService $collaboratorAvailability,
        protected ?NotPaidUntilActive $notPaidUntilActive = null
    ) {
    }

    /**
     * @inheritDoc
     * @throws RestException With status 422 when nothing selected can be paid now.
     * @throws DatastoreErrorException
     */
    public function process(Request $request): void
    {
        $ids = $request->getParam('obligationIds');

        // No selection means "everything owed", which generation filters itself.
        if (!is_array($ids) || $ids === []) {
            return;
        }

        /** @var Obligation[] $selected */
        $selected = $this->obligations->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => array_values(array_unique(array_map('intval', $ids)))],
        ]);

        if ($selected === []) {
            return;
        }

        $notPaid = $this->collaboratorAvailability->notPaidNow(
            array_map(fn(Obligation $obligation) => $obligation->getCollaboratorId(), $selected)
        );

        foreach ($selected as $obligation) {
            if (!isset($notPaid[$obligation->getCollaboratorId()])) {
                // Someone in the selection can be paid now.
                return;
            }
        }

        $skipped = array_map(
            fn(Obligation $obligation) => [
                'id' => $obligation->getId(),
                'status' => $obligation->getStatus(),
                'reason' => match ($notPaid[$obligation->getCollaboratorId()]) {
                    CollaboratorAvailabilityService::NOT_PAID_NOT_YET_ACTIVE => self::REASON_NOT_YET_ACTIVE,
                    CollaboratorAvailabilityService::NOT_PAID_TURNED_AWAY => self::REASON_NEVER_ACTIVE,
                    default => self::REASON,
                },
            ],
            array_values($selected)
        );

        throw new RestException(
            \esc_html($this->message($notPaid)),
            ['type' => 'no_payable_obligations', 'skipped' => $skipped], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            422
        );
    }

    /**
     * Why nothing was created, in the words the admin reads.
     *
     * @param array<int, string> $notPaid
     */
    protected function message(array $notPaid): string
    {
        $reasons = array_unique(array_values($notPaid));

        if ($reasons === [CollaboratorAvailabilityService::NOT_PAID_GONE]) {
            return 'No fulfillments were created. None of the selected obligations can be paid, because '
                . (count($notPaid) === 1 ? 'their collaborator is' : 'their collaborators are')
                . ' in the trash or deleted. Restore the collaborator, then generate again.';
        }

        if ($reasons === [CollaboratorAvailabilityService::NOT_PAID_NOT_YET_ACTIVE]) {
            if (count($notPaid) === 1) {
                $collaboratorId = (int) array_key_first($notPaid);
                $name = $this->notPaidUntilActive?->name($collaboratorId) ?? 'This collaborator';

                return 'No fulfillments were created. ' . NotPaidUntilActive::message($name);
            }

            return "No fulfillments were created. The collaborators who earned these aren't active yet, so they weren't paid. Each of them is paid once they're active.";
        }

        if ($reasons === [CollaboratorAvailabilityService::NOT_PAID_TURNED_AWAY]) {
            if (count($notPaid) === 1) {
                $name = $this->notPaidUntilActive?->name((int) array_key_first($notPaid)) ?? 'This collaborator';

                return "No fulfillments were created. {$name} was turned away before they were ever active, so this won't be paid.";
            }

            return "No fulfillments were created. The collaborators who earned these were turned away before they were ever active, so these won't be paid.";
        }

        return "No fulfillments were created. None of the selected obligations can be paid now, because their collaborators are in the trash, deleted, not active yet or were turned away before they were ever active.";
    }
}
