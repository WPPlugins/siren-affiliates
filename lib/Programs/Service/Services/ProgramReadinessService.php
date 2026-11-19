<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Events\ProgramReadinessCheckRegistryInitiated;
use Siren\Programs\Core\Interfaces\ProgramReadinessCheck;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Registries\ProgramReadinessCheckRegistry;

/**
 * Says what a program still needs before it can run, so a draft can be
 * saved half set up and still never go live unfinished.
 *
 * It reads the stored program and lays the request's values over it, so the
 * same check serves a create, an update that sends only some fields, a bulk
 * action that sends none, and a recipe program. The request wins for every
 * key it sends.
 *
 * It holds no rules of its own. The first time it runs it broadcasts
 * ProgramReadinessCheckRegistryInitiated, and then asks every registered
 * ProgramReadinessCheck what is missing. CoreProgramReadinessCheck holds the
 * rules every edition shares. Plus adds CascadeGroupReadinessCheck: for each
 * engagement type whose calculation needs walker capabilities (a cascade), a
 * collaborator group is bound and its structure provides them
 * (`engagementTypes.<type>.collaboratorGroupId`). Lite has no cascades, so it
 * has no such check.
 *
 * The result lists every missing key once, sorted by the create wizard's
 * step that sets it: basics (`name`, `units`), links (`engagementTypes...`),
 * credit (`incentiveResolverType`), earn (`incentiveType`,
 * `incentiveTypeArgs...`). Within a step, CoreProgramReadinessCheck's keys
 * come first in its order, then other checks' keys in the order the checks
 * were added.
 */
class ProgramReadinessService
{
    public function __construct(
        protected EventStrategy $events,
        protected ProgramReadinessCheckRegistry $checks,
        protected InstanceProvider $provider,
        protected LoggerStrategy $logger,
        protected ProgramDatastore $programs,
        protected ProgramEngagementTypeDatastore $engagementTypes,
        protected IncentiveConfigDatastore $incentiveConfigs
    ) {
    }

    /** The wizard step that sets each request field, in step order. */
    protected const STEPS = [
        'name' => 0,
        'units' => 0,
        'engagementTypes' => 1,
        'incentiveResolverType' => 2,
        'incentiveType' => 3,
        'incentiveTypeArgs' => 3,
    ];

    protected bool $registryInitiated = false;

    /**
     * The keys the program still needs, in the order above. Empty when it is ready.
     *
     * @param int|null $programId The stored program, or null for one not yet created.
     * @param array<string, mixed> $requestParams The request's parameters, laid over the stored values.
     * @return list<string>
     * @throws RecordNotFoundException When `$programId` names no program.
     * @throws DatastoreErrorException When the stored program, or what a rule reads, can't be read. Logged with the program id first. Never answered as ready.
     */
    public function missingForLive(?int $programId, array $requestParams = []): array
    {
        try {
            $definition = $this->definition($programId, $requestParams);
            $missing = [];

            foreach ($this->orderedChecks() as $check) {
                foreach ($check->missing($programId, $definition) as $key) {
                    $missing[$key] = $key;
                }
            }
        } catch (RecordNotFoundException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf(
                'Program %s: the readiness check could not read what it needs.',
                $programId === null ? '(new)' : (string) $programId
            ), ['programId' => $programId]);

            throw $e;
        }

        $keys = array_values($missing);
        usort($keys, fn(string $a, string $b): int => $this->stepOf($a) <=> $this->stepOf($b));

        return $keys;
    }

    /**
     * The stored program with the request's values laid over it, in the
     * request's shape. The request wins for every key it sends. An engagement
     * type map replaces the stored one, as saving it does, and incentive
     * arguments are laid over the stored ones key by key, as saving them is.
     *
     * @param array<string, mixed> $requestParams
     * @return array<string, mixed>
     * @throws RecordNotFoundException When `$programId` names no program.
     * @throws DatastoreErrorException When the stored program can't be read.
     */
    protected function definition(?int $programId, array $requestParams): array
    {
        if ($programId === null) {
            return $requestParams;
        }

        $program = $this->programs->find($programId);

        if (!$program instanceof Program) {
            throw new DatastoreErrorException('The program datastore returned something that is not a program.');
        }

        $engagementTypes = [];
        foreach ($this->engagementTypes->getProgramEngagementTypes($programId) as $row) {
            $engagementTypes[$row->getEngagementType()] = ['calculationType' => $row->getCalculationType()];
        }

        $arguments = [];
        foreach ($this->incentiveConfigs->getConfigs($programId) as $config) {
            $arguments[$config->getKey()] = $config->getValue();
        }

        $definition = array_replace([
            'name' => $program->getName(),
            'units' => $program->getUnits(),
            'incentiveType' => $program->getIncentiveType(),
            'incentiveResolverType' => $program->getIncentiveResolverType(),
            'engagementTypes' => $engagementTypes,
            'incentiveTypeArgs' => $arguments,
        ], $requestParams);

        if (is_array($requestParams['incentiveTypeArgs'] ?? null)) {
            $definition['incentiveTypeArgs'] = array_replace($arguments, $requestParams['incentiveTypeArgs']);
        } else {
            $definition['incentiveTypeArgs'] = $arguments;
        }

        return $definition;
    }

    /**
     * The registered checks, CoreProgramReadinessCheck first, then the rest in
     * the order they were added. The first call broadcasts the registry event.
     *
     * @return list<ProgramReadinessCheck>
     */
    protected function orderedChecks(): array
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new ProgramReadinessCheckRegistryInitiated($this->checks, $this->provider));
            $this->registryInitiated = true;
        }

        $core = [];
        $others = [];

        foreach ($this->checks->getAll() as $class => $check) {
            if (!$check instanceof ProgramReadinessCheck) {
                continue;
            }

            if ($class === CoreProgramReadinessCheck::class) {
                $core[] = $check;
            } else {
                $others[] = $check;
            }
        }

        return array_merge($core, $others);
    }

    /**
     * The wizard step that sets the field a key starts with. A key no step
     * owns sorts after every step.
     */
    protected function stepOf(string $key): int
    {
        $field = explode('.', $key, 2)[0];

        return self::STEPS[$field] ?? count(self::STEPS);
    }
}
