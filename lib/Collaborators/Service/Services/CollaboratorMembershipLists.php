<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Core\Interfaces\MembershipKind;
use Siren\Collaborators\Core\Interfaces\MembershipKindStorageService;
use Siren\Collaborators\Core\Interfaces\MembershipList;
use Siren\Collaborators\Core\Interfaces\MembershipListStorageService;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Collaborators\Core\Services\PlacesGivenOtherwise;
use Siren\Collaborators\Service\Middlewares\RequiresPlanForMembershipLists;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Core\Support\SentParam;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Validations\Core\IsBoolean;

/**
 * The one owner of the lists of places a collaborator create or update takes:
 * the `programs`, `distributors` and `groups` a person is in, and any list a
 * domain registers later ({@see MembershipList}).
 *
 * It answers three things for every registered list, so no route and no
 * listener repeats them:
 *
 * - What a request adds to the list ({@see adds()}). A place the person
 *   already has a row at is kept, not added. So is one they hold another
 *   way, such as through a group, unless the request sets `ownPlacesOnly`.
 * - Whether the plan may add it ({@see planGate()}). A route puts the gate
 *   before its validation, and a list the plan leaves out is refused when
 *   it adds someone. Keeping or dropping places stays open on every plan.
 * - The save ({@see save()}), which only a single create or update reaches,
 *   through {@see \Siren\Collaborators\Service\Listeners\SaveCollaboratorMembershipLists}.
 *   A bulk action or a read carrying the same fields writes nothing.
 *
 * A list is the whole list. The save reads the places the person has a row
 * at through the list's {@see MembershipKind}, then makes one ledger call per
 * place that changed, in the signed-in member's name: a removal for each
 * place dropped and an add for each one gained. A place kept is not written,
 * so its row and its hold stay as they are and whoever put the person there
 * still holds them. Each change is recorded on the event, so the route
 * announces one leave and one join for the save. A null list is a list left
 * out, on both platforms. An empty list takes the person out of every place.
 *
 * A request that also sends a list whose places give others, as `groups`
 * does, defers the places it adds to the other lists to the event, unless it
 * sets `ownPlacesOnly`, since the groups it leaves the person in are saved
 * after. {@see PlacesListedWithGroups} adds the ones no group then gives.
 *
 * A dropped place that no longer exists, whose row older data left behind,
 * has the row cleared through the kind with no hold work, no change recorded
 * and nothing announced, and the save goes on. A failed read or write is
 * logged at error with the place and the collaborator, and the route answers
 * 500. A build that has not registered a list's kind saves nothing for it.
 */
class CollaboratorMembershipLists
{
    public function __construct(
        protected MembershipListStorageService $lists,
        protected MembershipKindStorageService $kinds,
        protected MembershipLedger $ledger,
        protected PlacesGivenOtherwise $givenOtherwise,
        protected PlanGate $plan,
        protected LoggerStrategy $logger,
        protected ?CurrentMemberId $member = null
    ) {
    }

    /**
     * Every list this build takes, in the order they were registered.
     *
     * @return MembershipList[]
     */
    public function all(): array
    {
        return $this->lists->getAll();
    }

    /**
     * The gate a collaborator route puts before its validation. It refuses a
     * request that adds someone to a place the plan leaves out.
     *
     * @param string|null $idParam The field naming the collaborator an update changes, or null for a create.
     */
    public function planGate(?string $idParam = null): RequiresPlanForMembershipLists
    {
        return new RequiresPlanForMembershipLists($this, $this->plan, $this->logger, $idParam);
    }

    /**
     * The places of the list the request would add the person to.
     *
     * @param int|null $collaboratorId The person an update changes, or null for a create, where every place named is added.
     * @return list<int>
     * @throws RecordNotFoundException When the person does not exist in the caller's organization.
     * @throws DatastoreErrorException When what the person holds could not be read.
     */
    public function adds(Request $request, MembershipList $list, ?int $collaboratorId): array
    {
        if (!SentParam::withValue($request, $list->getField())) {
            return [];
        }

        $kind = $this->kinds->get($list::getId());
        $named = self::ids($request->getParam($list->getField()));

        if ($kind === null || $named === []) {
            return [];
        }

        if ($collaboratorId === null) {
            return $named;
        }

        $new = array_values(array_diff($named, self::ids($kind->placeIdsOf($collaboratorId))));

        if ($new !== [] && $list->canBeGivenOtherwise() && !self::ownPlacesOnly($request)) {
            $new = $this->givenOtherwise->notGivenOtherwise($collaboratorId, $list::getId(), $new);
        }

        return $new;
    }

    /**
     * Saves every list the create or update request sends.
     *
     * @throws RestException When a list could not be saved.
     */
    public function save(CollaboratorActionEvent $event): void
    {
        if (!$event->isSingleSave()) {
            return;
        }

        foreach ($this->all() as $list) {
            $this->saveList($event, $list);
        }
    }

    /**
     * @throws RestException
     */
    protected function saveList(CollaboratorActionEvent $event, MembershipList $list): void
    {
        $request = $event->getRequest();
        $type = $list::getId();

        if (!SentParam::withValue($request, $list->getField())) {
            return;
        }

        $kind = $this->kinds->get($type);
        if ($kind === null) {
            return;
        }

        $collaboratorId = $event->getCollaboratorId();
        $wanted = self::ids($request->getParam($list->getField()));
        $placeId = null;

        try {
            $cause = MembershipCause::person($this->member?->get());
            $current = self::ids($kind->placeIdsOf($collaboratorId));

            foreach (array_diff($current, $wanted) as $placeId) {
                try {
                    $event->recordChange($this->ledger->remove(new MembershipPlace($type, $placeId), [$collaboratorId], $cause));
                } catch (RecordNotFoundException $e) {
                    // The place is gone and older data left the row: clear it.
                    $kind->deleteRowsAtMissingPlace($placeId, [$collaboratorId]);
                }
            }

            $placeId = null;
            $adding = array_values(array_diff($wanted, $current));

            if ($adding !== [] && $list->canBeGivenOtherwise() && !self::ownPlacesOnly($request)) {
                if ($this->sendsPlacesThatGiveOthers($request)) {
                    // The groups the request leaves them in decide, and those are saved after this.
                    foreach ($adding as $deferred) {
                        $event->deferAdd(new MembershipPlace($type, $deferred));
                    }
                    $adding = [];
                } else {
                    // Asked only of places they have no own row at, as the answer counts own rows too.
                    $adding = $this->givenOtherwise->notGivenOtherwise($collaboratorId, $type, $adding);
                }
            }

            $fields = $list->getNewRowFields();
            foreach ($adding as $placeId) {
                $place = new MembershipPlace($type, $placeId);
                $event->recordChange($fields === []
                    ? $this->ledger->add($place, [$collaboratorId], $cause)
                    : $this->ledger->add($place, [$collaboratorId], $cause, [$collaboratorId => $fields]));
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not save the collaborator\'s %s.', $list->getField()), [
                'placeType' => $type,
                'placeId' => $placeId,
                'collaboratorIds' => [$collaboratorId],
            ], LoggerLevel::Error);

            throw new RestException(\esc_html(sprintf('Something went wrong when binding the %s to the collaborator.', $list->getField())), [], 500);
        }
    }

    /** Whether the request sends a list whose places give places of other lists. */
    protected function sendsPlacesThatGiveOthers(Request $request): bool
    {
        foreach ($this->all() as $list) {
            if ($list->givesOtherPlaces() && SentParam::withValue($request, $list->getField())) {
                return true;
            }
        }

        return false;
    }

    /** Whether the request says its lists name the person's own places only. */
    protected static function ownPlacesOnly(Request $request): bool
    {
        return IsBoolean::parse($request->getParam('ownPlacesOnly')) === true;
    }

    /**
     * Positive ids, each once, in the order given.
     *
     * @param mixed $ids
     * @return list<int>
     */
    protected static function ids($ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $clean = [];
        foreach ($ids as $id) {
            $id = is_numeric($id) ? (int) $id : 0;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }

        return array_values($clean);
    }
}
