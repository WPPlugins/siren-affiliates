<?php

namespace Siren\Fulfillments\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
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
 * @see \Siren\Fulfillments\Rest\Service\GetFulfillments
 */
class PayoutStatusFilterMiddleware implements Middleware
{
    public const PARAM = 'payoutStatus';

    /** The payout statuses a list may be narrowed by. */
    public const STATUSES = ['paid', 'unpaid', 'processing', 'failed'];

    public function __construct(protected PayoutDatastore $payouts)
    {
    }

    public function process(Request $request): void
    {
        if (!$request->hasParam(self::PARAM)) {
            return;
        }

        $status = $request->getParam(self::PARAM);

        if (!is_string($status) || $status === '') {
            return;
        }

        try {
            /** @var Payout[] $payouts */
            $payouts = $this->payouts->andWhere([
                ['column' => 'status', 'operator' => '=', 'value' => $status],
            ]);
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
