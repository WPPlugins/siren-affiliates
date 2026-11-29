<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleRecorded;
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
 * "A purchase is recorded" (Source 16397 v1.11, "Where in the sale chain").
 * It listens to {@see SaleRecorded}, which fires before anything is scored,
 * so a consumer that acts inline acts before the sale's rewards are worked
 * out.
 *
 * Contract:
 * - One subject per sale that names a customer: `customerId` is Siren's
 *   customer record for the sale
 *   ({@see RuleTriggerActivityFacts::customerIdOfTransaction()}, the row
 *   `RecordSaleCustomer` wrote at the default priority, before the
 *   dispatcher), with the sale's `transactionId` and the event's
 *   `opportunityId`. It names no collaborator.
 * - A sale whose event carries no customer gives no subject and reads
 *   nothing.
 * - A sale whose event names a customer but has no customer record gives no
 *   subject, and logs one warning, "A sale names a customer, but Siren has
 *   no customer record for it, so no rule ran for the sale.", with
 *   `triggerId`, `transactionId` and `opportunityId`. The recorder failed or
 *   ran late, and an operator needs to know.
 * - It reads the customer row for every sale that names a customer, with or
 *   without settings, since the event carries what the store reported and
 *   not Siren's record id. That one read is the trigger's cost. The
 *   dispatcher asks only in an org where a rule uses the trigger.
 * - Settings ({@see \Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs}):
 *   `products` (any of the sale's products,
 *   {@see RuleTriggerFacts::productIdsOfTransaction()} against
 *   {@see RuleTriggerFacts::currentProductIds()} of the setting), and
 *   `minimumAmount` with `currency`
 *   ({@see RuleTriggerActivityFacts::saleTotals()}: the total in `currency`
 *   reaches it, or, with no currency, the total in any one currency does.
 *   A `currency` with no amount matches a sale that has a total in it).
 *   Each is read only when the rule has it.
 * - The key is the sale's, not the customer's: {@see getDedupeKey()} is the
 *   shared formula with the customer left out. A customer record merged or
 *   linked again between a delivery and its replay keeps the key. One sale
 *   recorded once gives one key, and a test sale reaches the consumer like
 *   any other.
 * - A failed read reaches the consumer.
 * - Built without its readers (by hand, in a test), a sale that names a
 *   customer throws {@see \LogicException}. The container supplies them.
 *   Without a logger it still gives no subject for a missing record. The
 *   container always builds it with one.
 * - Recheck: `products` from the subject's transaction. A changed
 *   `minimumAmount` or `currency` tests both against the sale's totals, with
 *   the other read from the subject's current settings, so a changed
 *   currency is held to the amount the rule has now.
 */
final class PurchaseRecordedRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCustomer, ProvidesSale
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
        return SharedRuleTriggerIds::PURCHASE_RECORDED;
    }

    public function getName(): string
    {
        return 'A purchase is recorded';
    }

    public function getDescription(): string
    {
        return 'A store records a purchase by a customer, before its rewards are worked out. On some checkouts that is before the order is paid.';
    }

    public function getGroup(): string
    {
        return 'Sales';
    }

    public function getTriggeringEvents(): array
    {
        return [SaleRecorded::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof SaleRecorded) || $event->getCustomer() === null) {
            return [];
        }

        $transactionId = $event->getTransaction()->getId();
        $customerId = $this->requireActivity()->customerIdOfTransaction($transactionId);

        if ($customerId === null) {
            $this->logger?->warning('A sale names a customer, but Siren has no customer record for it, so no rule ran for the sale.', [
                'triggerId' => self::getId(),
                'transactionId' => $transactionId,
                'opportunityId' => $event->getOpportunityId(),
            ]);

            return [];
        }

        return $this->subjectsOfSale($customerId, $transactionId, $event->getOpportunityId(), $args);
    }
}
