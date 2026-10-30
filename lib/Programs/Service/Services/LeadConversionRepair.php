<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Lets Fixed per Lead programs credit leads.
 *
 * Before 3.6.256 the program editor started every new program crediting
 * sales only, and a Fixed per Lead program kept that, so it never paid on a
 * lead. This adds "lead" to the conversion types of each such program and
 * keeps the program for a notice that names it. The types the program
 * already had stay. Leads from before the repair are not credited.
 *
 * Safe to run again: a program that credits leads is left alone.
 */
class LeadConversionRepair
{
    /** The notice the repaired programs belong to. */
    public const NOTICE = 'lead-conversions';

    /** The incentive type that pays on leads. */
    public const INCENTIVE_TYPE = 'leadFixed';

    public const CONVERSION_TYPE = 'lead';

    public function __construct(
        protected ProgramDatastore $programs,
        protected IncentiveConfigDatastore $configs,
        protected UpgradeFindings $findings
    ) {
    }

    /**
     * @return list<int> The ids of the programs repaired.
     * @throws DatastoreErrorException
     */
    public function repair(): array
    {
        try {
            /** @var Program[] $programs */
            $programs = $this->programs->andWhere([
                ['column' => 'incentiveType', 'operator' => '=', 'value' => self::INCENTIVE_TYPE],
            ]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $repaired = [];

        foreach ($programs as $program) {
            $types = self::decode($this->configs->getConfig($program->getId(), 'activeConversionTypes'));

            if (in_array(self::CONVERSION_TYPE, $types, true)) {
                continue;
            }

            $types[] = self::CONVERSION_TYPE;
            $this->configs->setConfig($program->getId(), 'activeConversionTypes', json_encode($types));
            $this->findings->record(self::NOTICE, (string) $program->getId(), ['programId' => $program->getId()]);
            $repaired[] = $program->getId();
        }

        return $repaired;
    }

    /**
     * The stored conversion types as a list of strings.
     *
     * @return list<string>
     */
    public static function decode(mixed $stored): array
    {
        $types = is_string($stored) ? json_decode($stored, true) : $stored;

        if (!is_array($types)) {
            return [];
        }

        return array_values(array_filter($types, 'is_string'));
    }
}
