<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Inbound\Core\Support\InternalRequest;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Interfaces\ProgramReadinessCheck;
use Siren\Programs\Core\Models\Program;

/**
 * The readiness rules every edition shares. Each one missing adds its key,
 * in this order:
 *
 * 1. `name`: non-empty text.
 * 2. `units`: a non-currency unit (NON_CURRENCY_UNITS) or one of the
 *    organization's currencies, for every program.
 * 3. `engagementTypes`: at least one registered engagement type.
 * 4. `incentiveResolverType`: a registered resolver, or the program's stored legacy one.
 * 5. `incentiveType`: a registered incentive type.
 * 6. Each argument the incentive type requires, such as
 *    `incentiveTypeArgs.transactionPercent`, as the incentive's create
 *    validations (IncentiveValidationsInitiated) mark required.
 *
 * Description, who can earn, filters and actions are never required: a
 * program with no one enrolled is valid and pays no one.
 *
 * Registered by RegisterCoreProgramReadinessCheck.
 */
class CoreProgramReadinessCheck implements ProgramReadinessCheck
{
    public function __construct(
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected CurrencyProviderService $currencies,
        protected EngagementTriggerStrategyProviderService $engagementTypes,
        protected IncentiveStorageService $incentives,
        protected IncentiveResolverStorageService $resolvers,
        protected ProgramDatastore $programs
    ) {
    }

    /**
     * Units that name no currency and that programs have always stored, such
     * as `percentage`. Any program may use them, and a recipe names them as
     * written. This is the one definition of them.
     */
    public const NON_CURRENCY_UNITS = ['currency', 'percentage'];

    /** @inheritDoc */
    public function missing(?int $programId, array $definition): array
    {
        $missing = [];

        if (!$this->hasName($definition)) {
            $missing[] = 'name';
        }

        if (!$this->hasCurrency($definition)) {
            $missing[] = 'units';
        }

        if (!$this->hasEngagementType($definition)) {
            $missing[] = 'engagementTypes';
        }

        if (!$this->hasResolver($programId, $definition)) {
            $missing[] = 'incentiveResolverType';
        }

        $incentiveType = $this->text($definition['incentiveType'] ?? null);

        if ($incentiveType === '' || !in_array($incentiveType, $this->incentives->getKeys(), true)) {
            $missing[] = 'incentiveType';

            return $missing;
        }

        return array_merge($missing, $this->missingIncentiveArguments($incentiveType, $definition));
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected function hasName(array $definition): bool
    {
        return $this->text($definition['name'] ?? null) !== '';
    }

    /**
     * A non-currency unit (NON_CURRENCY_UNITS) counts for any program, and so
     * does one of the organization's currencies. Any other code is not ready,
     * whether or not the program stored it or has gone live, so a program in a
     * currency that was deleted can't be turned on or saved until it has a
     * currency the organization has.
     *
     * @param array<string, mixed> $definition
     */
    protected function hasCurrency(array $definition): bool
    {
        $units = $this->text($definition['units'] ?? null);

        return $units !== '' && (in_array($units, self::NON_CURRENCY_UNITS, true) || in_array($units, $this->currencies->getCurrencyIdentifiers(), true));
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected function hasEngagementType(array $definition): bool
    {
        $types = $definition['engagementTypes'] ?? null;

        if (!is_array($types)) {
            return false;
        }

        $registered = $this->engagementTypes->getKeys();

        foreach (array_keys($types) as $type) {
            if (in_array((string) $type, $registered, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A registered resolver counts. So does the one the program already
     * stores, even when nothing registers it any more, so an edit to a program
     * made under a resolver that has since gone is not refused for it.
     *
     * @param array<string, mixed> $definition
     * @throws DatastoreErrorException When the stored program can't be read.
     */
    protected function hasResolver(?int $programId, array $definition): bool
    {
        $resolver = $this->text($definition['incentiveResolverType'] ?? null);

        if ($resolver === '') {
            return false;
        }

        if (in_array($resolver, $this->resolvers->getKeys(), true)) {
            return true;
        }

        $program = $this->storedProgram($programId);

        return $program !== null && $program->getIncentiveResolverType() === $resolver;
    }

    /**
     * The stored program, or null for a new program or one that is gone.
     *
     * @throws DatastoreErrorException When the stored program can't be read.
     */
    protected function storedProgram(?int $programId): ?Program
    {
        if ($programId === null) {
            return null;
        }

        try {
            $program = $this->programs->find($programId);
        } catch (RecordNotFoundException) {
            // Expected: the program is gone, so it has no stored resolver or units to fall back on.
            return null;
        }

        if (!$program instanceof Program) {
            throw new DatastoreErrorException('The program datastore returned something that is not a program.');
        }

        return $program;
    }

    /**
     * The arguments the incentive type requires that the definition does not
     * hold, as `incentiveTypeArgs.<arg>`, in the order the incentive's
     * validations are added.
     *
     * @param array<string, mixed> $definition
     * @return list<string>
     */
    protected function missingIncentiveArguments(string $incentiveType, array $definition): array
    {
        $arguments = $definition['incentiveTypeArgs'] ?? [];
        $arguments = is_array($arguments) ? $arguments : [];

        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Create);
        $this->events->broadcast($event);

        $missing = [];

        foreach ($event->getValidations() as $key => $validation) {
            if (!str_starts_with((string) $key, 'incentiveTypeArgs.') || !$this->isRequired((string) $key, $validation)) {
                continue;
            }

            $argument = substr((string) $key, strlen('incentiveTypeArgs.'));
            $value = $arguments[$argument] ?? null;

            if ($value === null || (is_string($value) && trim($value) === '')) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * Whether the validation set demands the field. A required set reports
     * REQUIRED for a request that lacks the field, and a set that is not
     * required reports nothing for it.
     */
    protected function isRequired(string $key, ValidationSet $validation): bool
    {
        foreach ($validation->getValidationFailures($key, new InternalRequest([])) as $failure) {
            if (($failure['type'] ?? null) === 'REQUIRED') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $value
     */
    protected function text($value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
