<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Services\ExpiryGrace;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Names each program whose engagement expiry got one grace window, with its
 * expiry and the day it starts ending engagements, until an admin dismisses
 * it. A program whose expiry was removed since drops out.
 *
 * @implements CanHandle<AdminNoticesRequested>
 */
class AddExpiryGraceNotice implements CanHandle
{
    public function __construct(
        protected UpgradeFindings $findings,
        protected ProgramDatastore $programs,
        protected EngagementExpiryService $expiry,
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

        foreach ($this->findings->all(ExpiryGrace::NOTICE) as $key => $finding) {
            $item = $this->itemFor((string) $key, (int) ($finding['until'] ?? 0));

            if ($item !== null) {
                $items[] = $item;
            }
        }

        $event->add(new AdminNotice(
            ExpiryGrace::NOTICE,
            $this->translator->translate('Engagement expiry now applies to these programs'),
            [
                $this->translator->translate('Siren now ends an engagement once it goes longer than its program\'s expiry without activity. Earlier versions saved the expiry but never applied it.'),
                $this->translator->translate('So that no collaborator loses a customer overnight, each program below ends nothing before the date shown. Until then every engagement keeps earning. Change an expiry on the program if it is wrong.'),
            ],
            $items,
            AdminNotice::DISMISS_NOTICE
        ));
    }

    protected function itemFor(string $key, int $until): ?AdminNoticeItem
    {
        $seconds = $this->expiry->getExpirationSeconds((int) $key);

        if ($seconds === null || $until <= 0) {
            return null;
        }

        try {
            /** @var Program $program */
            $program = $this->programs->find((int) $key);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        return new AdminNoticeItem(
            $key,
            sprintf(
                /* translators: 1: program name, 2: the expiry, such as 30 days, 3: a date. */
                $this->translator->translate('%1$s ends engagements with no activity for %2$s, starting %3$s.'),
                (string) $program->getName(),
                $this->duration($seconds),
                gmdate('F j, Y', $until)
            ),
            [new AdminNoticeLink($this->translator->translate('Edit program'), '/programs/' . $program->getId())]
        );
    }

    protected function duration(int $seconds): string
    {
        if ($seconds % 86400 === 0) {
            $days = intdiv($seconds, 86400);

            return sprintf($this->translator->translatePlural('%d day', '%d days', $days), $days);
        }

        $hours = max(1, intdiv($seconds, 3600));

        return sprintf($this->translator->translatePlural('%d hour', '%d hours', $hours), $hours);
    }
}
