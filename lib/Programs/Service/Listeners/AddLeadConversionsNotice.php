<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Services\LeadConversionRepair;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Names the Fixed per Lead programs {@see LeadConversionRepair} set to
 * credit leads, and says leads from before stay unpaid, until an admin
 * dismisses it.
 *
 * @implements CanHandle<AdminNoticesRequested>
 */
class AddLeadConversionsNotice implements CanHandle
{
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

        foreach (array_keys($this->findings->all(LeadConversionRepair::NOTICE)) as $key) {
            try {
                /** @var Program $program */
                $program = $this->programs->find((int) $key);
            } catch (RecordNotFoundException $e) {
                continue;
            }

            $items[] = new AdminNoticeItem(
                (string) $key,
                (string) $program->getName(),
                [new AdminNoticeLink($this->translator->translate('Edit program'), '/programs/' . $program->getId())]
            );
        }

        $event->add(new AdminNotice(
            LeadConversionRepair::NOTICE,
            $this->translator->translate('These Fixed per Lead programs now pay on leads'),
            [
                $this->translator->translate('They were saved to credit sales only, so they never paid on a lead. Siren now credits leads for them.'),
                $this->translator->translate('Leads that came in before this update stay unpaid.'),
            ],
            $items,
            AdminNotice::DISMISS_NOTICE
        ));
    }
}
