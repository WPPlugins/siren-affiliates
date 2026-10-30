<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Coupons\Core\Support\CreditCouponType;
use Siren\Coupons\Service\Services\CouponAliasMirror;
use Siren\Coupons\Service\Services\CreditCouponRecords;

/**
 * Writes every coupon alias change to Siren's coupon records as well, while
 * both exist.
 *
 * It listens at the datastore, so every writer is covered without changing
 * any of them: the coupon panels' shared binding, the Coupon codes screen,
 * the alias routes, recipe imports, the migration channel and collaborator
 * merges. The alias row stays the source of truth until the switch, and a
 * downgrade reads aliases that are still current. Store credit codes
 * (`credit_coupon_{CURRENCY}`) become credit records, marked by currency.
 *
 * It's registered only where coupon tables exist. A site that reads its
 * records from Siren Cloud keeps none, and Siren Cloud mirrors the alias
 * writes the site sends.
 *
 * @implements CanHandle<RecordCreated|RecordUpdated|RecordDeleted>
 */
class MirrorCouponAliasWrites implements CanHandle
{
    public function __construct(
        protected CouponAliasMirror $mirror,
        protected CreditCouponRecords $credits
    ) {
    }

    /**
     * Holds a code under an alias type: a store credit code in its credit
     * records, any other coupon code through the mirror.
     */
    protected function hold(string $type, string $code, int $holderId): void
    {
        $credit = CreditCouponType::of($type);

        if ($credit !== null) {
            $this->credits->hold($credit, $code, $holderId);

            return;
        }

        $this->mirror->hold($type, $code, $holderId);
    }

    protected function free(string $type, string $code, ?int $formerHolderId): void
    {
        $credit = CreditCouponType::of($type);

        if ($credit !== null) {
            $this->credits->free($credit, $code);

            return;
        }

        $this->mirror->free($type, $code, $formerHolderId);
    }

    public function handle(Event $event): void
    {
        if ($event instanceof RecordCreated) {
            $alias = $event->getRecord();

            if ($alias instanceof Alias) {
                $this->hold($alias->getType(), $alias->getCode(), $alias->getCollaboratorId());
            }

            return;
        }

        if ($event instanceof RecordDeleted) {
            if ($event->getType() === Alias::class) {
                $identity = $event->getIdentity();
                $this->free((string) ($identity['type'] ?? ''), (string) ($identity['code'] ?? ''), isset($identity['collaboratorId']) ? (int) $identity['collaboratorId'] : null);
            }

            return;
        }

        if ($event->getType() === Alias::class) {
            $before = $event->getIdentity();
            $after = [...$before, ...$event->getData()];

            $moved = ($before['type'] ?? null) !== ($after['type'] ?? null) || ($before['code'] ?? null) !== ($after['code'] ?? null);

            if ($moved) {
                $this->free((string) ($before['type'] ?? ''), (string) ($before['code'] ?? ''), isset($before['collaboratorId']) ? (int) $before['collaboratorId'] : null);
            }

            if (isset($after['collaboratorId'])) {
                $this->hold((string) ($after['type'] ?? ''), (string) ($after['code'] ?? ''), (int) $after['collaboratorId']);
            }
        }
    }
}
