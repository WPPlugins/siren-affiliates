<?php

namespace Siren\Collaborators\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * A collaborator was created, read, updated or deleted through REST. The
 * listeners of a create or an update write the record's program,
 * distributor and group memberships through the membership ledger, and
 * each reports the changes its ledger calls made with recordChange(), so
 * the route that raised the event announces one leave per person for every
 * place the save took them out of.
 *
 * Only the collaborator create and update routes raise it as a single
 * save, by passing `$singleSave` true. Those are the routes that validate
 * the request's fields and stand for saving one collaborator. Every other
 * route that raises it, such as the bulk route, the list read, the delete
 * route or an application decline, leaves it false. The listeners that
 * write from the request extend
 * {@see \Siren\Collaborators\Service\Rest\Listeners\CollaboratorSaveListener},
 * so they write nothing for those, whatever fields the request carries.
 * The action type cannot tell them apart, since the bulk route raises
 * Update for `activate`.
 */
class CollaboratorActionEvent extends ModelRestActionEvent
{
    protected static string $model = Collaborator::class;
    protected ?int $collaboratorId = null;

    /** @var \ArrayObject<int, MembershipChange> Every change recorded, in the order recorded. */
    private readonly \ArrayObject $changes;

    /** @var \ArrayObject<int, MembershipPlace> Places to add once the request's groups are applied. */
    private readonly \ArrayObject $deferred;

    /**
     * @param bool $singleSave True only from the collaborator create and update routes.
     */
    public function __construct(string $action, Request $request, Response $response, protected readonly bool $singleSave = false)
    {
        parent::__construct($action, $request, $response);

        /** @var \ArrayObject<int, MembershipChange> $changes */
        $changes = new \ArrayObject();
        $this->changes = $changes;

        /** @var \ArrayObject<int, MembershipPlace> $deferred */
        $deferred = new \ArrayObject();
        $this->deferred = $deferred;
    }

    /**
     * Whether the collaborator create or update route raised this event: a
     * Create or an Update raised as a single save. Every listener that
     * writes a collaborator's record from the request acts only when this
     * is true.
     */
    public function isSingleSave(): bool
    {
        return $this->singleSave && in_array($this->getAction(), [ActionTypes::Create, ActionTypes::Update], true);
    }

    /**
     * Keeps a place the request listed, that the person is not in, to add
     * once the request's groups are applied, when it does not say its
     * lists are own places only. Whether a group gives the place then
     * decides whether it is added.
     *
     * @see \Siren\Collaborators\Service\Services\PlacesListedWithGroups
     */
    public function deferAdd(MembershipPlace $place): void
    {
        $this->deferred->append($place);
    }

    /**
     * @return list<MembershipPlace> The places deferred, in the order deferred.
     */
    public function getDeferredAdds(): array
    {
        return array_values($this->deferred->getArrayCopy());
    }

    /**
     * Keeps a change a listener's ledger call made, in the order listeners
     * report them.
     */
    public function recordChange(MembershipChange $change): void
    {
        $this->changes->append($change);
    }

    /**
     * @return list<MembershipChange> Every change recorded, in the order recorded.
     */
    public function getChanges(): array
    {
        return array_values($this->changes->getArrayCopy());
    }

    /**
     * Gets the program ID.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        if(!$this->collaboratorId) {
            if($this->getAction() === ActionTypes::Create) {
                $this->collaboratorId = (int)Arr::get($this->response->getJson(), 'id');
            }else{
                $this->collaboratorId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->collaboratorId;
    }
}