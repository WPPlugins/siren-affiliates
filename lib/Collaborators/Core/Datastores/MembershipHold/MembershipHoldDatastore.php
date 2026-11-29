<?php

namespace Siren\Collaborators\Core\Datastores\MembershipHold;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastore as MembershipHoldDatastoreInterface;
use Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastoreHandler;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipHold;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Hands every call to the handler the platform binds: the database handler
 * where Siren keeps its own records, the unkept one on a connected site.
 */
class MembershipHoldDatastore implements MembershipHoldDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /** @var MembershipHoldDatastoreHandler */
    protected Datastore $datastoreHandler;

    public function __construct(MembershipHoldDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function open(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause, ?DateTimeInterface $startedAt, ?DateTimeInterface $endsAt = null): int
    {
        return $this->datastoreHandler->open($place, $collaboratorIds, $cause, $startedAt, $endsAt);
    }

    public function openHolds(MembershipPlace $place, array $collaboratorIds, bool $withEndingsInFlight = false): array
    {
        return $this->datastoreHandler->openHolds($place, $collaboratorIds, $withEndingsInFlight);
    }

    public function endOpen(
        MembershipPlace $place,
        array $collaboratorIds,
        MembershipCause $endCause,
        DateTimeInterface $at,
        ?MembershipCause $ofCause = null,
        ?array $rowData = null
    ): int {
        return $this->datastoreHandler->endOpen($place, $collaboratorIds, $endCause, $at, $ofCause, $rowData);
    }

    public function forCollaborator(int $collaboratorId): array
    {
        return $this->datastoreHandler->forCollaborator($collaboratorId);
    }

    public function forCollaborators(array $collaboratorIds): array
    {
        return $this->datastoreHandler->forCollaborators($collaboratorIds);
    }

    public function openForCollaborator(int $collaboratorId): array
    {
        return $this->datastoreHandler->openForCollaborator($collaboratorId);
    }

    public function due(DateTimeInterface $now, int $limit): array
    {
        return $this->datastoreHandler->due($now, $limit);
    }

    public function endOne(int $holdId, MembershipCause $endCause, DateTimeInterface $at, bool $finished, ?array $rowData = null): int
    {
        return $this->datastoreHandler->endOne($holdId, $endCause, $at, $finished, $rowData);
    }

    public function lease(int $holdId, DateTimeInterface $at): int
    {
        return $this->datastoreHandler->lease($holdId, $at);
    }

    public function finish(int $holdId, DateTimeInterface $at): int
    {
        return $this->datastoreHandler->finish($holdId, $at);
    }

    public function retryLater(int $holdId, int $attempts, string $error, DateTimeInterface $nextAttemptAt): int
    {
        return $this->datastoreHandler->retryLater($holdId, $attempts, $error, $nextAttemptAt);
    }

    public function giveUp(int $holdId, int $attempts, string $error, DateTimeInterface $at): int
    {
        return $this->datastoreHandler->giveUp($holdId, $attempts, $error, $at);
    }

    public function reopen(MembershipHold $ended, MembershipCause $cause, DateTimeInterface $startedAt): int
    {
        return $this->datastoreHandler->reopen($ended, $cause, $startedAt);
    }

    public function anyOpenAddedBy(string $source, int $sourceId): bool
    {
        return $this->datastoreHandler->anyOpenAddedBy($source, $sourceId);
    }

    public function countOpenAddedBy(string $source, int $sourceId): int
    {
        return $this->datastoreHandler->countOpenAddedBy($source, $sourceId);
    }

    public function openAddedByCollaborators(string $source, int $sourceId, int $limit, int $offset = 0, int $afterId = 0): array
    {
        return $this->datastoreHandler->openAddedByCollaborators($source, $sourceId, $limit, $offset, $afterId);
    }

    public function spansAt(MembershipPlace $place, array $collaboratorIds): array
    {
        return $this->datastoreHandler->spansAt($place, $collaboratorIds);
    }
}
