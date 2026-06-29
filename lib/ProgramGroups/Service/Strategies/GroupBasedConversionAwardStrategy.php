<?php

namespace Siren\ProgramGroups\Service\Strategies;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Services\GroupSorterStorageService;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ProgramGroupConversionTriggered;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\Conversions\Core\Services\ConversionAwardService;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A conversion award strategy that groups programs and uses sorting/priority logic
 * to determine which program in a group wins the conversion.
 */
class GroupBasedConversionAwardStrategy implements ConversionAwardStrategy
{
    protected ConversionAwardService $conversionAwardService;
    protected GroupSorterStorageService $groupSorterStorageService;
    protected EventStrategy $eventStrategy;
    protected ProgramsProgramGroupsDatastore $programsProgramGroups;

    /**
     * Initializes the strategy with required dependencies for group-based conversion processing.
     *
     * @param ConversionAwardService $conversionAwardService Service for awarding conversions to programs.
     * @param GroupSorterStorageService $groupSorterStorageService Service for retrieving group-specific sorting strategies.
     * @param EventStrategy $eventStrategy Service for broadcasting conversion events.
     * @param ProgramsProgramGroupsDatastore $programsProgramGroups Datastore for querying program-group associations.
     */
    public function __construct(
        ConversionAwardService $conversionAwardService,
        GroupSorterStorageService $groupSorterStorageService,
        EventStrategy $eventStrategy,
        ProgramsProgramGroupsDatastore $programsProgramGroups
    )
    {
        $this->conversionAwardService = $conversionAwardService;
        $this->groupSorterStorageService = $groupSorterStorageService;
        $this->eventStrategy = $eventStrategy;
        $this->programsProgramGroups = $programsProgramGroups;
    }

    /**
     * Groups programs by the group they belong to.
     *
     * @param Program[] $programs
     * @return Program[][] Programs grouped by their group ID. If the program is not a part of a group, add it to group "0".
     */
    protected function groupPrograms(array $programs): array
    {
        $grouped = [];
        foreach ($programs as $program) {
            try {
                $group = $this->programsProgramGroups->getProgramGroupForProgram($program->getId());
                $groupId = $group ? $group->getId() : 0; // Default to ungrouped if no group
            } catch (\Exception $e) {
                $groupId = 0; // Default to ungrouped on error
            }

            if(!isset($grouped[$groupId])){
                $grouped[$groupId] = [];
            }
            $grouped[$groupId][] = $program;
        }
        return $grouped;
    }

    /**
     * @param int $groupId
     * @param array $programGroup
     * @param int $opportunityId
     * @return Program[] The programs, sorted in the order they should run for conversion.
     */
    protected function sortGroup(int $groupId, array $programGroup, int $opportunityId): array
    {
        $sorter = $this->groupSorterStorageService->getSorterForGroup($groupId);

        if(!$sorter){
            return $programGroup;
        }

        return $sorter->sortPrograms($programGroup, $opportunityId);
    }

    /**
     * @inheritDoc
     */
    public function awardConversions(array $programs, ConversionInitialized $event, ?Transaction $transaction): void
    {
        $groupedPrograms = $this->groupPrograms($programs);

        foreach ($groupedPrograms as $programGroup) {
            // Get groupId using helper method for first program in group
            try {
                $group = $this->programsProgramGroups->getProgramGroupForProgram($programGroup[0]->getId());
                $groupId = $group ? $group->getId() : null;
            } catch (\Exception $e) {
                $groupId = null;
            }
            $isGroup = $groupId !== null && $groupId !== 0;

            if ($isGroup) {
                // Sort the group, using a resolver that's associated with the group.
                $programGroup = $this->sortGroup($groupId, $programGroup, $event->getOpportunityId());
            }

            foreach ($programGroup as $program) {
                $conversions = $this->conversionAwardService->maybeAwardConversion(
                    $program,
                    $event->getOpportunityId(),
                    $transaction,
                    $event->getConversionType()
                );

                // Break out if the program was awarded, and this program is in a group.
                if ($isGroup && !empty($conversions)) {
                    // Broadcast an event when a conversion is triggered on a program group
                    $this->eventStrategy->broadcast(new ProgramGroupConversionTriggered(
                        $program,
                        Arr::filter($programGroup, fn(Program $current) => $current->getId() !== $program->getId()),
                        $event->getOpportunityId(),
                        $transaction
                    ));
                    break;
                }
            }
        }
    }
}
