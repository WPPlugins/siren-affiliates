<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `programs` stanza to a recipe export by enumerating
 * {@see Program} rows from the live datastore.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddProgramsToRecipeExport implements CanHandle
{
    public function __construct(
        protected ProgramDatastore $programs,
        protected ProgramEngagementTypeDatastore $engagementTypes,
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('programs')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('programs', (int) $this->programs->countAndWhere([]));
                return;
            }

            /** @var list<Program> $records */
            $records = $this->programs->where([]);
            $out = [];
            foreach ($records as $program) {
                $entry = [
                    'name' => $program->getName(),
                    'description' => $program->getDescription(),
                    'incentiveType' => $program->getIncentiveType(),
                    'incentiveResolverType' => $program->getIncentiveResolverType(),
                    'status' => $program->getStatus(),
                    'units' => $program->getUnits(),
                ];

                $engagementEntries = $this->exportEngagementTypes($program->getId());
                if ($engagementEntries !== []) {
                    $entry['engagementTypes'] = $engagementEntries;
                }

                $out['program_' . $program->getId()] = $entry;
            }
            if ($out !== []) {
                $event->addStanza('programs', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @return list<array{type: string, value?: int, calculationType?: string, args?: array<string, mixed>}>
     */
    protected function exportEngagementTypes(int $programId): array
    {
        $entries = [];
        try {
            /** @var list<ProgramEngagementType> $rows */
            $rows = $this->engagementTypes->where([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
            foreach ($rows as $row) {
                $entry = ['type' => $row->getEngagementType()];
                $calcType = $row->getCalculationType();

                $args = $this->loadConfigArgs('programEngagementTypeArg', $row->getId());

                if ($calcType === 'fixed' || $calcType === '') {
                    if (isset($args['value']) && is_numeric($args['value'])) {
                        $entry['value'] = (int) $args['value'];
                    }
                } else {
                    $entry['calculationType'] = $calcType;
                    if ($args !== []) {
                        $entry['args'] = $args;
                    }
                }

                $entries[] = $entry;
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    protected function loadConfigArgs(string $type, int $rowId): array
    {
        $args = [];
        try {
            $rows = $this->configs->where([
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $rowId],
            ]);
            foreach ($rows as $config) {
                $args[$config->getKey()] = $config->getValue();
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $args;
    }
}
