<?php

namespace Siren\Mappings\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\MappingSetService;
use Siren\Mappings\Core\Services\ProductOwnerService;

/**
 * Moves each LearnDash course's owner to where every platform keeps its
 * product owners, `ld_product` ({@see ProductOwnerService}).
 *
 * LearnDash once kept a course's author as its one owner under
 * `ld_course`. The owner now joins any the course already has under
 * `ld_product`, up to {@see ProductOwnerService::MAX_OWNERS}, and the
 * `ld_course` link goes. A course whose owner could not be written keeps its
 * `ld_course` link, and the failure is logged.
 *
 * On a site connected to Siren Cloud the links are read and written in Cloud,
 * which keeps them by the site's Property, so the move covers them too.
 * WordPress runs it through its versioned upgrades. Running it again finds
 * nothing to move.
 */
class MoveLearnDashCourseOwners implements UpgradeRoutine
{
    /** The type LearnDash kept a course's owner under before. */
    public const OLD_TYPE = 'ld_course';

    /** LearnDash's short name, whose product owners are `ld_product`. */
    public const PLATFORM = 'ld';

    public function __construct(
        protected MappingDatastore $mappings,
        protected MappingSetService $mappingSet,
        protected ProductOwnerService $owners,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        try {
            /** @var array<int, Mapping> $rows */
            $rows = $this->mappings->andWhere([
                ['column' => 'externalType', 'operator' => '=', 'value' => self::OLD_TYPE],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnerService::OWNER_LOCAL_TYPE],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        $byCourse = [];

        foreach ($rows as $row) {
            $byCourse[(string) $row->getExternalId()][] = $row->getLocalId();
        }

        $moved = 0;

        foreach ($byCourse as $courseId => $legacyOwners) {
            if ($this->move((string) $courseId, $legacyOwners)) {
                $moved++;
            }
        }

        if ($moved > 0) {
            $this->logger->info(sprintf('Moved the owners of %d LearnDash courses to their product owners.', $moved));
        }
    }

    /**
     * Moves one course's older owners. Answers whether it did.
     *
     * @param list<int> $legacyOwners
     */
    protected function move(string $courseId, array $legacyOwners): bool
    {
        $type = ProductOwnerService::typeFor(self::PLATFORM);

        try {
            $owners = ProductOwnerService::ownerIds([...$this->owners->owners($type, $courseId), ...$legacyOwners]);
            $this->owners->replace($type, $courseId, array_slice($owners, 0, ProductOwnerService::MAX_OWNERS));
            $this->mappingSet->replaceSet([
                ['column' => 'externalId', 'operator' => '=', 'value' => $courseId],
                ['column' => 'externalType', 'operator' => '=', 'value' => self::OLD_TYPE],
                ['column' => 'localType', 'operator' => '=', 'value' => ProductOwnerService::OWNER_LOCAL_TYPE],
            ], []);
        } catch (TooManyProductOwnersException | DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        return true;
    }
}
