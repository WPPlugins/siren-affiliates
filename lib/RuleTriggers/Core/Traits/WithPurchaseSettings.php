<?php

namespace Siren\RuleTriggers\Core\Traits;

use Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * What the two purchase triggers share: the settings, how a sale is matched
 * against them, the recheck of a stored sale and the sale's key.
 *
 * The using class holds `$activity`, `$facts` and `$logger`, each nullable. A reader a rule needs and the class wasn't
 * built with throws {@see \LogicException}, so a missing reader never passes
 * or drops a sale silently. The container always supplies them.
 *
 * Settings: `products` (any of the sale's products, each product the setting
 * names followed to the product it was merged into), and `minimumAmount` with
 * `currency` (the sale's total in `currency` reaches the amount, or, with no
 * currency, the total in any one currency does. A currency with no amount
 * matches a sale that has a total in it). Each is read only when the rule has
 * it. Currencies never add together.
 *
 * The key is the shared formula with the customer left out, so a customer
 * record merged or linked again between a delivery and its replay keeps the
 * sale's key.
 */
trait WithPurchaseSettings
{
    use WithRuleTriggerDedupeKey {
        getDedupeKey as private sharedDedupeKey;
    }

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [
            CoreRuleTriggerArgs::products(),
            CoreRuleTriggerArgs::minimumAmount(),
            CoreRuleTriggerArgs::currency(),
        ];
    }

    /**
     * @param array<string, mixed> $args Left out of the key.
     * @throws \JsonException
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string
    {
        return $this->sharedDedupeKey($event, new RuleTriggerSubject(
            $subject->triggerId,
            $subject->args,
            $subject->collaboratorId,
            null,
            $subject->programIds,
            $subject->distributorIds,
            $subject->groupIds,
            $subject->propertyId,
            $subject->transactionId,
            $subject->opportunityId,
            $subject->recordIds,
            $subject->happenedAt
        ), $args);
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool
    {
        if (array_key_exists(CoreRuleTriggerArgs::PRODUCTS, $changed)) {
            $sold = $subject->transactionId === null ? [] : $this->requireFacts()->productIdsOfTransaction($subject->transactionId);

            if (!$this->namesCurrentProduct($changed, $sold)) {
                return false;
            }
        }

        if (array_key_exists(CoreRuleTriggerArgs::MINIMUM_AMOUNT, $changed) || array_key_exists(CoreRuleTriggerArgs::CURRENCY, $changed)) {
            $totals = $subject->transactionId === null ? [] : $this->requireActivity()->saleTotals($subject->transactionId);

            if (!$this->totalsReach($totals, $subject->args)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The subject of one sale linked to a customer record, or none when a
     * setting of the rule doesn't match the sale.
     *
     * @param array<string, mixed> $args
     * @return list<RuleTriggerSubject>
     */
    private function subjectsOfSale(int $customerId, int $transactionId, ?int $opportunityId, array $args): array
    {
        $present = static fn(string $key): bool => ($args[$key] ?? null) !== null;

        if ($present(CoreRuleTriggerArgs::PRODUCTS) && !$this->namesCurrentProduct($args, $this->requireFacts()->productIdsOfTransaction($transactionId))) {
            return [];
        }

        if (($present(CoreRuleTriggerArgs::MINIMUM_AMOUNT) || $present(CoreRuleTriggerArgs::CURRENCY)) && !$this->totalsReach($this->requireActivity()->saleTotals($transactionId), $args)) {
            return [];
        }

        return [new RuleTriggerSubject(
            self::getId(),
            $args,
            customerId: $customerId,
            transactionId: $transactionId,
            opportunityId: $opportunityId
        )];
    }

    /**
     * Whether any of the sale's products is one the setting names, each of
     * the setting's products followed to the product it was merged into.
     *
     * @param array<string, mixed> $args
     * @param list<int> $sold The sale's products as they are now.
     */
    private function namesCurrentProduct(array $args, array $sold): bool
    {
        $wanted = $args[CoreRuleTriggerArgs::PRODUCTS] ?? null;

        if ($wanted === null) {
            return true;
        }

        if ($sold === []) {
            return false;
        }

        return CoreRuleTriggerArgs::namesAny([CoreRuleTriggerArgs::PRODUCTS => $this->requireFacts()->currentProductIds(array_values(array_map('intval', (array) $wanted)))], CoreRuleTriggerArgs::PRODUCTS, $sold);
    }

    /**
     * Whether a currency's total reaches the minimum: the chosen currency's,
     * or with none chosen, any currency's.
     *
     * @param array<string, int> $totals The sale's total by currency code in capitals.
     * @param array<string, mixed> $args
     */
    private function totalsReach(array $totals, array $args): bool
    {
        $currency = $args[CoreRuleTriggerArgs::CURRENCY] ?? null;
        $minimum = $args[CoreRuleTriggerArgs::MINIMUM_AMOUNT] ?? null;

        if ($currency !== null) {
            $totals = array_intersect_key($totals, [strtoupper((string) $currency) => true]);
        }

        foreach ($totals as $total) {
            if ($minimum === null || $total >= $minimum) {
                return true;
            }
        }

        return false;
    }

    private function requireActivity(): RuleTriggerActivityFacts
    {
        return $this->activity ?? throw new \LogicException(\esc_html('The ' . self::getId() . ' rule trigger needs an activity reader to name the sale\'s customer.'));
    }

    private function requireFacts(): RuleTriggerFacts
    {
        return $this->facts ?? throw new \LogicException(\esc_html('The ' . self::getId() . ' rule trigger needs a facts reader to apply its settings.'));
    }
}
