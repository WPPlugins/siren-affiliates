<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Services\FixedAmountReview;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Names each fixed payout {@see FixedAmountReview} kept, with what it pays
 * today, until an admin dismisses it. A payout whose amount has changed
 * since is left out, because someone already entered it again.
 *
 * @implements CanHandle<AdminNoticesRequested>
 */
class AddFixedAmountsNotice implements CanHandle
{
    public function __construct(
        protected UpgradeFindings $findings,
        protected FixedAmountReview $review,
        protected ProgramDatastore $programs,
        protected CurrencyProviderService $currencies,
        protected CurrencyAmountService $amounts,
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

        foreach ($this->findings->all(FixedAmountReview::NOTICE) as $key => $finding) {
            $item = $this->itemFor((string) $key, $finding);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        $event->add(new AdminNotice(
            FixedAmountReview::NOTICE,
            $this->translator->translate('Check these fixed payout amounts'),
            [
                $this->translator->translate('An earlier program editor saved a typed fixed amount 100 times too small, so 10.00 was saved as 0.10.'),
                $this->translator->translate('Siren has not changed any amount. Open each program, enter the amount again if it is wrong, then dismiss it here.'),
            ],
            $items,
            AdminNotice::DISMISS_ITEM
        ));
    }

    /**
     * @param array<string, mixed> $finding
     */
    protected function itemFor(string $key, array $finding): ?AdminNoticeItem
    {
        $programId = (int) ($finding['programId'] ?? 0);
        $payoutKey = (string) ($finding['key'] ?? '');
        $stored = $this->review->storedAmount($programId, $payoutKey);

        if ($stored === null || $stored !== (int) ($finding['stored'] ?? -1)) {
            return null;
        }

        try {
            /** @var Program $program */
            $program = $this->programs->find($programId);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        $amount = $this->amounts->format($stored, $this->currencies->resolveCurrency($program->getUnits()));

        return new AdminNoticeItem(
            $key,
            sprintf($this->sentenceFor($payoutKey), (string) $program->getName(), $amount),
            [new AdminNoticeLink($this->translator->translate('Edit program'), '/programs/' . $programId)]
        );
    }

    protected function sentenceFor(string $payoutKey): string
    {
        return match ($payoutKey) {
            /* translators: 1: program name, 2: amount, such as $0.10. */
            'payoutPerProduct' => $this->translator->translate('%1$s pays %2$s per product sold.'),
            /* translators: 1: program name, 2: amount, such as $0.10. */
            'payoutPerLead' => $this->translator->translate('%1$s pays %2$s per lead.'),
            /* translators: 1: program name, 2: amount, such as $0.10. */
            default => $this->translator->translate('%1$s pays %2$s per sale.'),
        };
    }
}
