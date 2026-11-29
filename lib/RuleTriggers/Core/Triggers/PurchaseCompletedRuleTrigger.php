<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCustomer;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesSale;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithPurchaseSettings;

/**
 * "A purchase is completed" (Source 16397 v1.11, "Where in the sale chain").
 * It listens to {@see TransactionCompleted}, for a rule that should act only
 * once the store calls the order complete.
 *
 * Contract:
 * - One subject per completed sale whose transaction is linked to a customer
 *   record ({@see RuleTriggerActivityFacts::customerIdOfTransaction()}):
 *   `customerId`, the `transactionId`, and the transaction's own
 *   `opportunityId`. It names no collaborator.
 * - The event carries only the transaction, so the customer row is read for
 *   every completed sale, with or without settings. A sale with no customer
 *   record gives no subject and logs nothing, since the event can't say
 *   whether the sale named a customer.
 * - Settings, their reads, the missing-reader rule and the recheck are
 *   {@see PurchaseRecordedRuleTrigger}'s.
 * - The key is the shared formula with the customer left out. It differs
 *   from the recorded trigger's key for the same sale. A store may complete
 *   one order more than once (a status set back and forward). Each
 *   completion carries the same transaction and so the same key, and a
 *   consumer acts once.
 */
final class PurchaseCompletedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCustomer, ProvidesSale
{
    use WithArgDefinitions;
    use WithPurchaseSettings;

    public function __construct(
        protected ?RuleTriggerActivityFacts $activity = null,
        protected ?RuleTriggerFacts $facts = null,
        protected ?LoggerStrategy $logger = null
    ) {
    }

    public static function getId(): string
    {
        return SharedRuleTriggerIds::PURCHASE_COMPLETED;
    }

    public function getName(): string
    {
        return 'A purchase is completed';
    }

    public function getDescription(): string
    {
        return 'A store marks a customer\'s purchase complete, such as when the order is paid or fulfilled.';
    }

    public function getGroup(): string
    {
        return 'Sales';
    }

    public function getTriggeringEvents(): array
    {
        return [TransactionCompleted::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof TransactionCompleted)) {
            return [];
        }

        $transactionId = $event->getTransaction()->getId();
        $customerId = $this->requireActivity()->customerIdOfTransaction($transactionId);

        if ($customerId === null) {
            return [];
        }

        return $this->subjectsOfSale($customerId, $transactionId, $event->getTransaction()->getOpportunityId(), $args);
    }
}
