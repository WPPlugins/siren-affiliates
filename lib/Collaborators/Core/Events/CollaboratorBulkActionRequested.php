<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\BulkActionOutcome;

/**
 * Broadcast when the collaborator bulk route is asked for an action the
 * Collaborators domain does not run itself.
 *
 * A feature that adds a bulk action, such as adding collaborators to a
 * distributor, listens for its own action names and reports how many
 * records it changed. A bad request is signalled by throwing, the same way
 * {@see \Siren\Collaborators\Core\Services\CollaboratorBulkActionService}
 * does: InvalidArgumentException for a 400, RecordNotFoundException for a 404.
 * An action no listener takes is an invalid action.
 */
final class CollaboratorBulkActionRequested implements Event
{
    private readonly BulkActionOutcome $outcome;

    /**
     * @param array<int|string> $ids The collaborator ids the action applies to.
     * @param array<string, mixed> $params The request's other params, such as the id of the record to add them to.
     */
    public function __construct(
        private readonly string $action,
        private readonly array $ids,
        private readonly array $params = []
    ) {
        $this->outcome = new BulkActionOutcome();
    }

    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * @return array<int|string>
     */
    public function getIds(): array
    {
        return $this->ids;
    }

    public function getParam(string $name): mixed
    {
        return $this->params[$name] ?? null;
    }

    /**
     * Records that a listener ran the action, and how many records it changed.
     */
    public function setAffected(int $affected): void
    {
        $this->outcome->record($affected);
    }

    public function wasHandled(): bool
    {
        return $this->outcome->wasRecorded();
    }

    public function getAffected(): int
    {
        return $this->outcome->getAffected();
    }

    /**
     * Reports what a handler's ledger call changed, so the bulk service can
     * announce one leave per person for every place they left. The change is
     * kept on the outcome object, as the affected count is.
     */
    public function recordChange(\Siren\Collaborators\Core\Models\MembershipChange $change): void
    {
        $this->outcome->recordChange($change);
    }

    /**
     * @return list<\Siren\Collaborators\Core\Models\MembershipChange> In the order handlers reported them.
     */
    public function getChanges(): array
    {
        return $this->outcome->getChanges();
    }

    public static function getId(): string
    {
        return 'collaborator_bulk_action_requested';
    }
}
