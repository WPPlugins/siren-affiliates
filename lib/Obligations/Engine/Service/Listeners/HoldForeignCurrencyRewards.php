<?php

namespace Siren\Obligations\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Services\RewardHolds;
use Siren\Transactions\Core\Events\RevenueLinesSelected;
use Siren\Transactions\Core\Services\ForeignCurrencyLines;

/**
 * Holds a program's reward for an admin's review when the lines it pays on
 * include one in a currency the program does not pay in.
 *
 * Siren does not convert currencies. A 10% dollar program that pays on a
 * ¥10,000 order reads it as $10,000 and works out $1,000. The sale and its
 * lines are recorded and the reward is worked out that way, at face value,
 * and then held: it is issued as a draft that a program's auto-approve
 * setting does not approve, so it is never paid until an admin approves it
 * or its conversion. The admin can reject it instead.
 *
 * This runs on every platform and for every way a sale arrives: a Stripe or
 * Shopify order on Siren Cloud, a WordPress order, and a sale sent to the
 * sale endpoint.
 *
 * Only a reward worked out from the value of the lines is held. A program
 * that pays a fixed amount per sale or per product does not read the lines'
 * value, so its reward is the same in any currency and is not held.
 *
 * @see ForeignCurrencyLines The rule for which lines are foreign.
 * @see RewardHolds Carries the hold to the obligation the engine issues next.
 * @see \Siren\Obligations\Core\Events\RewardHeldForReview Announced once the sale's rewards are issued.
 * @implements CanHandle<RevenueLinesSelected>
 */
class HoldForeignCurrencyRewards implements CanHandle
{
    public function __construct(
        protected ForeignCurrencyLines $currencies,
        protected RewardHolds $holds,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RevenueLinesSelected $event
     */
    public function handle(Event $event): void
    {
        if (
            $event->getPayerType() !== RevenueLinesSelected::PAYER_PROGRAM
            || $event->isReversal()
            || $event->getConversionId() === null
        ) {
            return;
        }

        $foreign = $this->currencies->foreignCurrencies($event->getPayerUnits(), $event->getLines());

        if ($foreign === []) {
            return;
        }

        $this->holds->request($event->getConversionId(), ObligationHoldReasons::ForeignCurrency);

        $this->logger->info('A reward paid on lines in a currency the program does not pay in was held for review. Siren does not convert currencies.', [
            'transactionId' => $event->getTransaction()->getId(),
            'conversionId' => $event->getConversionId(),
            'programId' => $event->getPayerId(),
            'programCurrency' => $this->currencies->payerCurrency($event->getPayerUnits()),
            'lineCurrencies' => $foreign,
        ]);
    }
}
