<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Coupons\Service\Services\CouponUseRecorder;
use Siren\Transactions\Core\Services\TransactionCompletionService;
use Throwable;

/**
 * Once a sale is recorded, links each coupon code its order used to the
 * use: the one the shopper made at the cart on the same opportunity, or a
 * new one when the code wasn't used at the cart. It runs after the
 * conversions engine recorded the sale's transaction. Every sale is
 * recorded, so a sale with no opportunity links its codes too, to a use
 * with no opportunity, and a merchant's coupon counts every order that used it.
 *
 * @implements CanHandle<SaleTriggered>
 */
class LinkSaleToCouponUses implements CanHandle
{
    public function __construct(
        protected CouponUseRecorder $uses,
        protected TransactionCompletionService $transactions,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param SaleTriggered $event
     */
    public function handle(Event $event): void
    {
        if ($event->getCouponCodes() === []) {
            return;
        }

        try {
            $transaction = $this->transactions->findByBinding($event->getBindingId(), $event->getBindingDataType());

            if ($transaction === null) {
                return;
            }

            foreach ($event->getCouponCodes() as $code) {
                $this->uses->recordSale($code, $event->getSource(), $event->getOpportunityId(), $transaction->getId());
            }
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not link a sale to its coupon uses.', [
                'bindingId' => $event->getBindingId(),
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
