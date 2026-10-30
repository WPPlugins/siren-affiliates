<?php

namespace Siren\Fulfillments\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Refuses a fulfillment selection in which every obligation belongs to a
 * collaborator in the trash, or to one that no longer exists.
 *
 * Generation leaves those obligations out, so such a selection creates
 * nothing. Without this the admin was told only that nothing was created, or
 * that nothing selected could be paid, with no reason. The reason is the
 * trash, and the way forward is to restore the collaborator, so the answer
 * says that and lists each obligation with the reason `collaborator_trashed`.
 *
 * It looks at who the obligations belong to and not at their status. A
 * trashed collaborator is paid nothing whatever status their obligations
 * hold, so the refusal is true for all of them, and this class does not need
 * to know which statuses generation pays.
 *
 * A selection that also holds an obligation of a live collaborator is passed
 * on. Generation then pays what it can and leaves the trashed ones out.
 *
 * @see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService::generate()
 * @see CollaboratorAvailabilityService
 */
class RefuseTrashedCollaboratorSelectionMiddleware implements Middleware
{
    /** The reason given for each obligation in the refused selection. */
    public const REASON = 'collaborator_trashed';

    public function __construct(
        protected ObligationDatastore $obligations,
        protected CollaboratorAvailabilityService $collaboratorAvailability
    ) {
    }

    /**
     * @inheritDoc
     * @throws RestException With status 422 when nothing selected can be paid because of the trash.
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

        $gone = $this->collaboratorAvailability->filterGone(
            array_map(fn(Obligation $obligation) => $obligation->getCollaboratorId(), $selected)
        );

        foreach ($selected as $obligation) {
            if (!in_array($obligation->getCollaboratorId(), $gone, true)) {
                // Someone in the selection can still be paid.
                return;
            }
        }

        $skipped = array_map(
            fn(Obligation $obligation) => [
                'id' => $obligation->getId(),
                'status' => $obligation->getStatus(),
                'reason' => self::REASON,
            ],
            array_values($selected)
        );

        throw new RestException(
            \esc_html('No fulfillments were created. None of the selected obligations can be paid, because '
            . (count($gone) === 1 ? 'their collaborator is' : 'their collaborators are')
            . ' in the trash or deleted. Restore the collaborator, then generate again.'),
            ['type' => 'no_payable_obligations', 'skipped' => $skipped],
            422
        );
    }
}
