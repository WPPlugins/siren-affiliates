<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * On an edition without program groups, names the programs in each program
 * group an older Lite build ran, and says they all pay now, until an admin
 * dismisses it.
 *
 * @implements CanHandle<AdminNoticesRequested>
 * @see \Siren\Programs\Database\Service\UpgradeRoutines\ReportFormerProgramGroups
 */
class AddFormerProgramGroupsNotice implements CanHandle
{
    /** The notice the former groups belong to. */
    public const NOTICE = 'former-program-groups';

    /** A class only an edition with program groups ships. */
    public const PROGRAM_GROUPS = 'Siren\\ProgramGroups\\Core\\Models\\ProgramGroup';

    public function __construct(
        protected UpgradeFindings $findings,
        protected ProgramDatastore $programs,
        protected TranslationService $translator
    ) {
    }

    /**
     * @param AdminNoticesRequested $event
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        $items = [];

        foreach ($this->findings->all(self::NOTICE) as $key => $group) {
            $programs = $this->programsIn(is_array($group['programIds'] ?? null) ? $group['programIds'] : []);

            if (count($programs) < 2) {
                continue;
            }

            $name = trim((string) ($group['name'] ?? ''));
            $names = implode(', ', array_map(fn(Program $program) => (string) $program->getName(), $programs));

            $items[] = new AdminNoticeItem(
                (string) $key,
                $name === ''
                    /* translators: %s: the programs, separated by commas. */
                    ? sprintf($this->translator->translate('A former group: %s.'), $names)
                    /* translators: 1: the group's name, 2: the programs, separated by commas. */
                    : sprintf($this->translator->translate('%1$s: %2$s.'), $name, $names),
                array_map(
                    fn(Program $program) => new AdminNoticeLink((string) $program->getName(), '/programs/' . $program->getId()),
                    $programs
                )
            );
        }

        $event->add(new AdminNotice(
            self::NOTICE,
            $this->translator->translate('Programs from your former program groups now all pay'),
            [
                $this->translator->translate('In a program group only one program paid on each sale. Program groups need Siren Essentials, so each active program below now pays on the same sale.'),
                $this->translator->translate('Siren has not changed any program. Turn off the ones that should not pay, or upgrade to Siren Essentials to group them again.'),
            ],
            $items,
            AdminNotice::DISMISS_NOTICE
        ));
    }

    /**
     * @param array<int|string, mixed> $programIds
     * @return list<Program>
     */
    protected function programsIn(array $programIds): array
    {
        $programs = [];

        foreach ($programIds as $programId) {
            try {
                $program = $this->programs->find((int) $programId);
            } catch (RecordNotFoundException|DatastoreErrorException $e) {
                continue;
            }

            if ($program instanceof Program) {
                $programs[] = $program;
            }
        }

        return $programs;
    }
}
