<?php

namespace Siren\Fulfillments\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Interfaces\ListTimeZone;
use Siren\Core\Service\Middlewares\DayRangeFilterMiddleware;
use Siren\Core\Service\Services\UtcListTimeZone;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Narrows a fulfillment list to the fulfillments that hold at least one payout
 * in a given status.
 *
 * A fulfillment's own status says nothing about its payouts: a batch whose
 * automatic payout the provider refused stays 'pending'. `?payoutStatus=failed`
 * is how an admin finds the batches that need attention.
 *
 * Runs after {@see \Siren\Core\Service\Middlewares\FilterMiddleware} and adds
 * its clause to the `_filters` that middleware built, so it combines with the
 * `status` filter and the controller counts and pages the narrowed list as it
 * does any other.
 *
 * `waiting` means an unpaid payout held for missing details. `currency`, and
 * `from` and `to`, narrow it further, so a number on an analytics screen opens
 * the fulfillments that hold its payouts. With no status named, the days are
 * the day a payout was paid.
 *
 * @see \Siren\Fulfillments\Rest\Service\GetFulfillments
 */
class PayoutStatusFilterMiddleware implements Middleware
{
    public const PARAM = 'payoutStatus';

    /** The payout statuses a list may be narrowed by. */
    public const STATUSES = ['paid', 'unpaid', 'processing', 'failed', 'waiting'];

    public const WAITING = 'waiting';

    public function __construct(protected PayoutDatastore $payouts, protected ?ListTimeZone $zone = null)
    {
    }

    public function process(Request $request): void
    {
        $status = $request->hasParam(self::PARAM) ? $request->getParam(self::PARAM) : null;
        $status = is_string($status) && $status !== '' ? $status : null;
        $currency = $request->getParam('currency');
        $currency = is_string($currency) && $currency !== '' ? $currency : null;
        $bounds = DayRangeFilterMiddleware::bounds($request, ($this->zone ?? new UtcListTimeZone())->timeZone());
        $dated = $bounds['from'] !== null || $bounds['to'] !== null;

        if ($status === null && $currency === null && !$dated) {
            return;
        }

        $where = [];

        if ($status !== null) {
            $where[] = ['column' => 'status', 'operator' => '=', 'value' => $status === self::WAITING ? 'unpaid' : $status];
        }

        if ($status === self::WAITING) {
            // The same test the payout fact uses, and it leaves out a null as well as an empty reason.
            $where[] = ['column' => 'waitingReason', 'operator' => '!=', 'value' => ''];
        }

        if ($currency !== null) {
            $where[] = ['column' => 'currency', 'operator' => '=', 'value' => $currency];
        }

        if ($dated) {
            foreach (DayRangeFilterMiddleware::clauses($status === null ? 'datePaid' : 'dateCreated', $bounds) as $clause) {
                $where[] = $clause;
            }
        }

        try {
            /** @var Payout[] $payouts */
            $payouts = $this->payouts->andWhere($where);
        } catch (RecordNotFoundException $e) {
            $payouts = [];
        }

        $fulfillmentIds = array_values(array_unique(array_map(
            fn (Payout $payout) => $payout->getFulfillmentId(),
            $payouts
        )));

        $filters = $request->getParam('_filters') ?? [];

        // No payout has this status, so no fulfillment can match. An
        // impossible clause returns an empty list with a count of zero.
        $filters[] = [
            'type' => 'AND',
            'clauses' => [
                empty($fulfillmentIds)
                    ? ['column' => 'id', 'operator' => '=', 'value' => -1]
                    : ['column' => 'id', 'operator' => 'IN', 'value' => $fulfillmentIds],
            ],
        ];

        $request->setParam('_filters', $filters);
    }
}
