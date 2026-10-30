<?php

namespace Siren\Inbound\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Inbound\Core\Tasks\SettleExpiredHeldOrders;
use Siren\Inbound\Service\Services\HeldOrderExpiryService;
use Siren\Inbound\Service\Services\PendingOrderAliasService;
use Siren\Inbound\Service\Services\PendingRefundService;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Throwable;

/**
 * Settles held storefront orders whose hold ended unclaimed, in every org.
 *
 * The durable worker runs with no org context, and held orders are tenant
 * scoped, so this sets each org in turn before calling
 * {@see HeldOrderExpiryService::settleExpired()}. Everything that service
 * reads and writes, the engine gate included, then belongs to that org. One
 * org's failure is logged and the sweep moves on.
 *
 * The same sweep settles the order aliases and the refunds that arrived
 * before their orders ({@see PendingOrderAliasService::settle()},
 * {@see PendingRefundService::settle()}): it applies the ones whose order is
 * on record now and deletes the ones whose order never came. That needs no
 * open engine, since it records no sale.
 *
 * @implements CanHandleTask<SettleExpiredHeldOrders>
 */
class HandleSettleExpiredHeldOrders implements CanHandleTask
{
    public function __construct(
        private HeldOrderExpiryService $expiry,
        private OrgDatastore $orgs,
        private TenantContextProvider $tenantContext,
        private LoggerStrategy $logger,
        private ?PendingOrderAliasService $pendingAliases = null,
        private ?PendingRefundService $pendingRefunds = null,
    ) {
    }

    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());
            } catch (Throwable $e) {
                $this->logger->error("held order sweep: could not switch to org {$org->getId()}: {$e->getMessage()}");

                continue;
            }

            try {
                $this->expiry->settleExpired();
            } catch (Throwable $e) {
                $this->logger->error("held order sweep: could not settle expired held orders for org {$org->getId()}: {$e->getMessage()}");
            }

            try {
                $this->pendingAliases?->settle();
            } catch (Throwable $e) {
                $this->logger->error("held order sweep: could not settle pending order aliases for org {$org->getId()}: {$e->getMessage()}");
            }

            try {
                $this->pendingRefunds?->settle();
            } catch (Throwable $e) {
                $this->logger->error("held order sweep: could not settle kept refunds for org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
