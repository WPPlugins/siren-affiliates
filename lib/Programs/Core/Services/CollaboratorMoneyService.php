<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Services\CollaboratorProgramsReader;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Interfaces\CollaboratorMoneyReader;
use Siren\Programs\Core\Interfaces\MoneyDistributorsReader;
use Siren\Programs\Core\Interfaces\PendingApplications;
use Siren\Programs\Core\Models\MoneyAssumption;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\Program;

/**
 * The one reader of {@see CollaboratorMoneyReader}, in the current org. Its
 * rules are the interface's, and this class keeps them in one place.
 *
 * How it reads, at most a handful of indexed queries per call:
 *
 * 1. Her status, from her collaborator record (the record cache holds it).
 * 2. Her programs, through {@see CollaboratorProgramsReader::eligiblePrograms()},
 *    which already joins direct bindings and group bindings.
 * 3. Her distributors, through {@see MoneyDistributorsReader}, which holds
 *    none on Lite and reads getAllEligibleDistributorIds() and those records
 *    where distributors ship. Lite ships this domain and no distributors, so
 *    nothing here names a Distributions class.
 * 4. Each record's `units` through {@see CurrencyProviderService}: a built-in
 *    code is monetary, a custom code is monetary only when its row says so,
 *    an empty code is the org's default currency, and a code it can't find
 *    is not money (getCurrencyFromCode() answers null, so the unknown
 *    fallback that resolveCurrency() would call monetary never counts).
 *
 * 5. For {@see appliedForMoney()} only, her open applications through
 *    {@see PendingApplications}.
 *
 * It stops at the first record that pays money.
 *
 * {@see paysMoneyWithout()} is not part of the reusable interface. It reads
 * the same answer with one program, distributor or group binding left out,
 * which is how {@see MoneyFlips} reads the answer as it stood before a change
 * that touched many collaborators, and how {@see MoneyInvitePreview} counts.
 *
 * Packet pkt/money-reader.
 */
class CollaboratorMoneyService implements CollaboratorMoneyReader
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorProgramsReader $programs,
        protected ProgramDatastore $programRecords,
        protected MoneyDistributorsReader $distributors,
        protected CurrencyProviderService $currencies,
        protected PendingApplications $applications,
        protected ConfigDatastore $configs,
    ) {
    }

    /** Rows read per page when listing the programs she is bound to directly. */
    protected const DIRECT_PAGE = 100;

    /**
     * @inheritDoc
     */
    public function paysMoney(int $collaboratorId): bool
    {
        return $this->paysMoneyLeaving($collaboratorId, null);
    }

    /**
     * @inheritDoc
     */
    public function appliedForMoney(int $collaboratorId): bool
    {
        $collaborator = $this->collaborator($collaboratorId);

        if ($collaborator === null || $collaborator->getStatus() !== 'pending') {
            return false;
        }

        if ($this->holds($collaboratorId, null)) {
            return true;
        }

        $applied = $this->applications->appliedTo($collaboratorId);
        $programIds = $applied->programIds;
        $distributorIds = $applied->distributorIds;

        foreach ($applied->groupIds as $groupId) {
            $programIds = array_merge($programIds, $this->boundTo('program', $groupId));
            $distributorIds = array_merge($distributorIds, $this->boundTo('distributor', $groupId));
        }

        foreach (array_unique($distributorIds) as $distributorId) {
            if ($this->distributors->distributorPaysMoney((int) $distributorId)) {
                return true;
            }
        }

        return $this->anyProgramPays(array_values(array_unique(array_map('intval', $programIds))));
    }

    /**
     * @inheritDoc
     */
    public function programPaysMoney(int $programId): bool
    {
        return $this->anyProgramPays([$programId]);
    }

    /**
     * {@see paysMoney()} with one program or distributor, or one group's
     * binding to one, left out. Leaving out a group binding keeps the record
     * when she reaches it another way: directly, or through another group.
     *
     * @throws DatastoreErrorException
     */
    public function paysMoneyWithout(int $collaboratorId, MoneyAssumption $without): bool
    {
        return $this->paysMoneyLeaving($collaboratorId, $without);
    }

    /**
     * {@see paysMoney()} with every assumption left out at once, which is how
     * {@see MoneyFlips} reads the answer before two or more changes that no
     * sweep has read yet. One assumption reads as {@see paysMoneyWithout()}.
     *
     * @param list<MoneyAssumption> $without
     * @throws DatastoreErrorException
     */
    public function paysMoneyWithoutAll(int $collaboratorId, array $without): bool
    {
        if ($without === []) {
            return $this->paysMoney($collaboratorId);
        }

        if (count($without) === 1) {
            return $this->paysMoneyWithout($collaboratorId, $without[0]);
        }

        $collaborator = $this->collaborator($collaboratorId);

        if ($collaborator === null || $collaborator->getStatus() !== 'active') {
            return false;
        }

        foreach ($this->programs->eligiblePrograms($collaboratorId) as $program) {
            if ($this->pays($program) && !$this->leftOutByAny($program, $collaboratorId, $without)) {
                return true;
            }
        }

        return $this->distributors->moneyDistributorIds($collaboratorId, $without) !== [];
    }

    /**
     * Whether this program, or distributor, pays money as it stands, leaving
     * out nothing. For a group binding, the record it binds. A missing record
     * answers no.
     *
     * @throws DatastoreErrorException
     */
    public function sourcePaysMoney(MoneyAssumption $source): bool
    {
        return $source->type === MoneyCause::PROGRAM
            ? $this->anyProgramPays([$source->id])
            : $this->distributors->distributorPaysMoney($source->id);
    }

    /**
     * {@see paysMoney()} as it stood before she was added to these records,
     * read after the add. Adding her to a program, a distributor or a group can
     * only turn her answer from no to yes, so leaving the added records out
     * gives the answer before. A group is left out through every binding it
     * has, and a record she also holds directly stays.
     *
     * @param list<MoneyCause> $added
     * @throws DatastoreErrorException
     */
    public function paysMoneyWithoutAdded(int $collaboratorId, array $added): bool
    {
        $without = [];

        foreach ($added as $cause) {
            if ($cause->type === MoneyCause::GROUP) {
                foreach ($this->boundTo('program', $cause->id) as $programId) {
                    $without[] = MoneyAssumption::withoutGroupBinding($cause->id, MoneyCause::PROGRAM, $programId);
                }

                foreach ($this->boundTo('distributor', $cause->id) as $distributorId) {
                    $without[] = MoneyAssumption::withoutGroupBinding($cause->id, MoneyCause::DISTRIBUTOR, $distributorId);
                }
            } else {
                $without[] = new MoneyAssumption($cause->type, $cause->id);
            }
        }

        return $this->paysMoneyWithoutAll($collaboratorId, $without);
    }

    /**
     * Whether adding people to this record could start paying them: a program
     * or distributor that pays, or a group bound to one that does.
     *
     * @throws DatastoreErrorException
     */
    public function causePaysMoney(MoneyCause $cause): bool
    {
        if ($cause->type !== MoneyCause::GROUP) {
            return $this->sourcePaysMoney(new MoneyAssumption($cause->type, $cause->id));
        }

        if ($this->anyProgramPays($this->boundTo('program', $cause->id))) {
            return true;
        }

        foreach ($this->boundTo('distributor', $cause->id) as $distributorId) {
            if ($this->distributors->distributorPaysMoney($distributorId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The record that pays her money, to name the flip when no writer can: the
     * lowest program id she holds that pays, else the lowest distributor id.
     * Null when she holds none.
     *
     * @throws DatastoreErrorException
     */
    public function firstMoneyCause(int $collaboratorId): ?MoneyCause
    {
        $first = null;

        foreach ($this->programs->eligiblePrograms($collaboratorId) as $program) {
            if ($this->pays($program) && ($first === null || $program->getId() < $first)) {
                $first = $program->getId();
            }
        }

        if ($first !== null) {
            return MoneyCause::program($first);
        }

        $distributorIds = $this->distributors->moneyDistributorIds($collaboratorId);

        return $distributorIds === [] ? null : MoneyCause::distributor($distributorIds[0]);
    }

    /**
     * @param list<MoneyAssumption> $without
     * @throws DatastoreErrorException
     */
    protected function leftOutByAny(Program $program, int $collaboratorId, array $without): bool
    {
        foreach ($without as $assumption) {
            if ($this->leftOut($program, $collaboratorId, $assumption)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function paysMoneyLeaving(int $collaboratorId, ?MoneyAssumption $without): bool
    {
        $collaborator = $this->collaborator($collaboratorId);

        if ($collaborator === null || $collaborator->getStatus() !== 'active') {
            return false;
        }

        return $this->holds($collaboratorId, $without);
    }

    /**
     * Whether she holds a program or distributor that pays, whatever her own status.
     *
     * @throws DatastoreErrorException
     */
    protected function holds(int $collaboratorId, ?MoneyAssumption $without): bool
    {
        foreach ($this->programs->eligiblePrograms($collaboratorId) as $program) {
            if ($this->pays($program) && !$this->leftOut($program, $collaboratorId, $without)) {
                return true;
            }
        }

        return $this->distributors->holdsMoneyDistributor($collaboratorId, $without);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function collaborator(int $collaboratorId): ?Collaborator
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator : null;
    }

    /**
     * @param int[] $programIds
     * @throws DatastoreErrorException
     */
    protected function anyProgramPays(array $programIds): bool
    {
        if (empty($programIds)) {
            return false;
        }

        foreach ($this->programRecords->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => $programIds],
        ]) as $program) {
            if ($program instanceof Program && $this->pays($program)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The ids of the programs or distributors a collaborator group is bound to.
     *
     * @param 'program'|'distributor' $type
     * @return int[]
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
            $id = $this->recordIdOf($binding);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * The program or distributor a binding row belongs to: its subtype. Null for anything but a config row.
     */
    protected function recordIdOf(mixed $binding): ?int
    {
        return $binding instanceof Config ? (int) $binding->getSubtype() : null;
    }

    /**
     * Whether the assumption leaves this program out for her. A group binding
     * leaves it out only when she reaches it through no other way. A program
     * has one group binding, so the other way is a direct binding.
     *
     * @throws DatastoreErrorException
     */
    protected function leftOut(Program $program, int $collaboratorId, ?MoneyAssumption $without): bool
    {
        if ($without === null || $without->type !== MoneyCause::PROGRAM || $without->id !== $program->getId()) {
            return false;
        }

        return $without->groupId === null || !$this->boundDirectly($collaboratorId, $program->getId());
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function boundDirectly(int $collaboratorId, int $programId): bool
    {
        $offset = 0;

        do {
            $page = $this->programRecords->getCollaboratorPrograms($collaboratorId, static::DIRECT_PAGE, $offset);

            foreach ($page as $program) {
                if ($program->getId() === $programId) {
                    return true;
                }
            }

            $offset += static::DIRECT_PAGE;
        } while (count($page) === static::DIRECT_PAGE);

        return false;
    }

    /**
     * A program pays when it is active or paused (`inactive`) and its units are money.
     */
    protected function pays(Program $program): bool
    {
        return $this->unitsPayMoney((string) $program->getUnits(), (string) $program->getStatus());
    }

    /**
     * Whether a program or distributor with these units and this status pays
     * money. The one place the rule lives: a record as it is stored, and a
     * draft before it is saved ({@see MoneyInvitePreview}), are judged here.
     * Empty units read as the org's default currency, and a code the org
     * doesn't define is not money.
     */
    public function unitsPayMoney(string $units, string $status): bool
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return false;
        }

        $units = trim($units);
        $currency = $units === ''
            ? $this->currencies->getDefaultCurrency()
            : $this->currencies->getCurrencyFromCode($units);

        return $currency !== null && $currency->isMoney();
    }
}
