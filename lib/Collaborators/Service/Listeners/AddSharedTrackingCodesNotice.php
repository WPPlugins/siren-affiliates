<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Names each code that two or more collaborators hold today, with a link to
 * each holder, until every code has one holder. It can't be dismissed: it
 * goes away when the codes are settled and the check passes.
 *
 * @implements CanHandle<AdminNoticesRequested>
 * @see \Siren\Collaborators\Database\Service\Services\AliasHolderIndexCheck
 */
class AddSharedTrackingCodesNotice implements CanHandle
{
    /** The notice the shared codes belong to. */
    public const NOTICE = 'shared-tracking-codes';

    public function __construct(
        protected UpgradeFindings $findings,
        protected CollaboratorDatastore $collaborators,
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

        foreach ($this->findings->all(self::NOTICE) as $key => $shared) {
            $holders = [];

            foreach (is_array($shared['holders'] ?? null) ? $shared['holders'] : [] as $collaboratorId) {
                $holders[(int) $collaboratorId] = $this->nameOf((int) $collaboratorId);
            }

            if (count($holders) < 2) {
                continue;
            }

            $names = array_values($holders);
            $credited = array_shift($names);

            $items[] = new AdminNoticeItem(
                (string) $key,
                sprintf(
                    /* translators: 1: the code, 2: the collaborator credited today, 3: the other holders, separated by commas. */
                    $this->translator->translate('"%1$s" is held by %2$s, who is credited for it today, and by %3$s.'),
                    (string) ($shared['code'] ?? ''),
                    $credited,
                    implode(', ', $names)
                ),
                array_map(
                    fn(int $id, string $name) => new AdminNoticeLink($name, '/collaborators/' . $id),
                    array_keys($holders),
                    array_values($holders)
                )
            );
        }

        $event->add(new AdminNotice(
            self::NOTICE,
            $this->translator->translate('Some codes are shared by more than one collaborator'),
            [
                $this->translator->translate('A visit or sale through a shared code credits only one of its holders, so the others share a code that pays someone else.'),
                $this->translator->translate('Give every holder but one a new code. This notice goes away once each code has one holder.'),
            ],
            $items,
            AdminNotice::DISMISS_NONE
        ));
    }

    protected function nameOf(int $collaboratorId): string
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            $collaborator = null;
        }

        if ($collaborator instanceof Collaborator) {
            foreach ([$collaborator->getFullName(), $collaborator->getNickname(), $collaborator->getEmail()] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
            }
        }

        /* translators: %d: a collaborator's id. */
        return sprintf($this->translator->translate('collaborator #%d'), $collaboratorId);
    }
}
