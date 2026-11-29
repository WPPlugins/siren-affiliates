<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Programs\Core\Interfaces\AccountInviteAudience;
use Siren\Programs\Core\Interfaces\GroupMembersReader;
use Siren\Programs\Core\Interfaces\MoneyDistributorsReader;

/**
 * How many people a save would email an account invite, read before the save
 * so the editor can ask first (Alex, 2026-11-14 19:52). It writes nothing and
 * raises nothing.
 *
 * The count is the same rule {@see MoneyFlips} raises by, read the other way
 * round, narrowed to who gets the email (A299, decision 2): each collaborator
 * the draft would reach who is approved, answers no now, would answer yes
 * with the draft saved, and has no Siren account yet
 * ({@see AccountInviteAudience::withoutAccount()}).
 *
 * Every id the draft names is read in the current org. An id that names no
 * collaborator or group here counts for nothing (KB 589 D3).
 *
 * - {@see forProgram()}: the draft's units, status, collaborator group and
 *   direct collaborators. A new program has no id. A draft that would not
 *   pay money (internal units, or draft or trashed) counts 0 without reading
 *   anyone.
 * - {@see forDistributor()}: the same for a distributor.
 * - {@see forGroupMembers()}: collaborators about to join a group, counted
 *   for every money program and distributor the group is bound to.
 *
 * It reads at most {@see self::LIMIT} collaborators. Past that it answers
 * `{count: LIMIT, more: true}`, which the dialog words as "more than".
 *
 * Packet pkt/money-preview.
 */
class MoneyInvitePreview
{
    public const LIMIT = 1000;

    /** Collaborators looked at per read. */
    protected const BATCH = 100;

    public function __construct(
        protected CollaboratorMoneyService $money,
        protected AccountInviteAudience $audience,
        protected CollaboratorDatastore $collaborators,
        protected GroupMembersReader $groupMembers,
        protected MoneyDistributorsReader $distributors,
        protected ConfigDatastore $configs,
    ) {
    }

    /**
     * @param list<int> $collaboratorIds The direct collaborators the draft names.
     * @return array{count: int, more: bool}
     * @throws DatastoreErrorException
     */
    public function forProgram(?int $programId, string $units, string $status, ?int $collaboratorGroupId, array $collaboratorIds): array
    {
        return $this->forDraft($units, $status, $collaboratorGroupId, $collaboratorIds);
    }

    /**
     * @param list<int> $collaboratorIds
     * @return array{count: int, more: bool}
     * @throws DatastoreErrorException
     */
    public function forDistributor(?int $distributorId, string $units, string $status, ?int $collaboratorGroupId, array $collaboratorIds): array
    {
        return $this->forDraft($units, $status, $collaboratorGroupId, $collaboratorIds);
    }

    /**
     * @param list<int> $collaboratorIds The collaborators about to join.
     * @return array{count: int, more: bool}
     * @throws DatastoreErrorException
     */
    public function forGroupMembers(int $groupId, array $collaboratorIds): array
    {
        if ($groupId < 1 || !$this->groupBoundToMoney($groupId)) {
            return $this->answer(0, false);
        }

        return $this->count($this->capped($this->positive($collaboratorIds)));
    }

    /**
     * A draft that pays money reaches its direct collaborators and its
     * group's members. One that doesn't reaches no one, so nobody is read.
     *
     * @param list<int> $collaboratorIds
     * @return array{count: int, more: bool}
     * @throws DatastoreErrorException
     */
    protected function forDraft(string $units, string $status, ?int $collaboratorGroupId, array $collaboratorIds): array
    {
        if (!$this->money->unitsPayMoney($units, $status)) {
            return $this->answer(0, false);
        }

        $ids = $this->positive($collaboratorIds);

        if ($collaboratorGroupId !== null && $collaboratorGroupId > 0) {
            $ids = array_merge($ids, $this->groupMembers->memberIds($collaboratorGroupId, static::LIMIT + 1));
        }

        return $this->count($this->capped(array_values(array_unique($ids))));
    }

    /**
     * Counts the ones in the first LIMIT ids that the save would email. The
     * rest are left unread, and `more` says there were some.
     *
     * @param array{ids: list<int>, more: bool} $candidates
     * @return array{count: int, more: bool}
     * @throws DatastoreErrorException
     */
    protected function count(array $candidates): array
    {
        $count = 0;

        foreach (array_chunk($candidates['ids'], static::BATCH) as $batch) {
            foreach ($this->audience->withoutAccount($this->approved($batch)) as $collaboratorId) {
                if (!$this->money->paysMoney($collaboratorId)) {
                    $count++;
                }
            }
        }

        return $this->answer($count, $candidates['more']);
    }

    /**
     * The ones among $ids who are approved collaborators in this org. An id
     * from another org is not found here and drops out (KB 589 D3).
     *
     * @param list<int> $ids
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function approved(array $ids): array
    {
        $approved = [];

        foreach ($this->collaborators->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
            ['column' => 'status', 'operator' => '=', 'value' => 'active'],
        ]) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $approved[] = $this->idOf($collaborator);
            }
        }

        return $approved;
    }

    /**
     * @param list<int> $ids
     * @return array{ids: list<int>, more: bool}
     */
    protected function capped(array $ids): array
    {
        return ['ids' => array_slice($ids, 0, static::LIMIT), 'more' => count($ids) > static::LIMIT];
    }

    /**
     * @param int[] $ids
     * @return list<int>
     */
    protected function positive(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    }

    /**
     * Whether this group is bound, in this org, to a program or distributor
     * that pays money as it stands.
     *
     * @throws DatastoreErrorException
     */
    protected function groupBoundToMoney(int $groupId): bool
    {
        foreach ($this->boundTo('program', $groupId) as $programId) {
            if ($this->money->programPaysMoney($programId)) {
                return true;
            }
        }

        foreach ($this->boundTo('distributor', $groupId) as $distributorId) {
            if ($this->distributors->distributorPaysMoney($distributorId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param 'program'|'distributor' $type
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function boundTo(string $type, int $groupId): array
    {
        $ids = [];

        foreach ($this->configs->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'configKey', 'operator' => '=', 'value' => 'collaboratorGroupId'],
            ['column' => 'value', 'operator' => '=', 'value' => (string) $groupId],
        ]) as $binding) {
            if ($binding instanceof Config) {
                $ids[] = $this->recordIdOf($binding);
            }
        }

        return $ids;
    }

    protected function idOf(Collaborator $collaborator): int
    {
        return (int) $collaborator->getId();
    }

    protected function recordIdOf(Config $binding): int
    {
        return (int) $binding->getSubtype();
    }

    /**
     * @return array{count: int, more: bool}
     */
    protected function answer(int $count, bool $more): array
    {
        return ['count' => $count, 'more' => $more];
    }
}
