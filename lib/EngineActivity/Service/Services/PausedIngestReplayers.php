<?php

namespace Siren\EngineActivity\Service\Services;

use Siren\EngineActivity\Core\Interfaces\ReplaysPausedIngests;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\Events\Service\Rest\IngestEvent;
use Siren\Inbound\Service\Rest\ReceiveInboundWebhook;
use Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim;
use Siren\Inbound\Service\Rest\RecordStorefrontVisit;

/**
 * Finds the endpoint that replays each kind of paused event.
 *
 * Each endpoint that queues an event also finishes it, so the code that runs
 * on replay is the code that runs live.
 */
class PausedIngestReplayers
{
    /** @var array<string, ReplaysPausedIngests> */
    protected array $replayers;

    public function __construct(
        IngestEvent $events,
        ReceiveInboundWebhook $webhooks,
        RecordStorefrontVisit $storefrontVisits,
        RecordStorefrontOrderClaim $storefrontClaims
    ) {
        $this->replayers = [
            PausedIngest::KIND_EVENT => $events,
            PausedIngest::KIND_WEBHOOK => $webhooks,
            PausedIngest::KIND_STOREFRONT_VISIT => $storefrontVisits,
            PausedIngest::KIND_STOREFRONT_CLAIM => $storefrontClaims,
        ];
    }

    /**
     * @param string $kind A {@see PausedIngest} KIND_* value.
     * @return ReplaysPausedIngests|null Null for a kind nothing replays.
     */
    public function forKind(string $kind): ?ReplaysPausedIngests
    {
        return $this->replayers[$kind] ?? null;
    }
}
