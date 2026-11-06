<?php

namespace Siren\Inbound\Service\Probes;

use DateTimeImmutable;
use Siren\Inbound\Core\Interfaces\InboundUrlProvider;
use Siren\Inbound\Core\Interfaces\StripeWebhookEndpoints;
use Siren\Reporting\Core\Interfaces\ConnectionProbe;
use Siren\Reporting\Core\Models\ProbeFinding;
use Siren\Reporting\Core\Models\WatchedConnection;

/**
 * Asks Stripe whether its webhook endpoint for an idle Stripe connection is
 * still there and turned on, using the Stripe key Siren already holds.
 *
 * - An endpoint at the connection's address that is on: ok, just a slow day.
 * - One that Stripe turned off: broken.
 * - None at the connection's address while the account sends to Siren from
 *   another: the endpoint was deleted or still uses an old address, broken.
 * - No key, a key that cannot list endpoints, or an account with no
 *   endpoint for Siren at all: nothing shows the key is the store's own
 *   account, so the probe cannot tell.
 */
class StripeWebhookEndpointProbe implements ConnectionProbe
{
    public const SOURCE = 'stripe';

    public const DISABLED = 'Stripe turned off the webhook endpoint that sends sales to Siren.';

    public const GONE = 'The webhook endpoint that sent sales to Siren is gone from Stripe, or still uses an old address.';

    public function __construct(
        protected StripeWebhookEndpoints $endpoints,
        protected InboundUrlProvider $urls
    ) {
    }

    public function probe(WatchedConnection $connection, DateTimeImmutable $now): ?ProbeFinding
    {
        $inbound = LiveInboundConnections::connectionOf($connection);

        if ($inbound === null || $inbound->getSourceSlug() !== self::SOURCE) {
            return null;
        }

        $endpoints = $this->endpoints->list();

        if ($endpoints === null) {
            return null;
        }

        $prefix = $this->sirenPrefix();
        $toSiren = array_values(array_filter(
            $endpoints,
            fn(array $endpoint): bool => $endpoint['livemode'] && str_starts_with(self::normalize($endpoint['url']), $prefix)
        ));

        if ($toSiren === []) {
            return null;
        }

        $url = self::normalize($this->urls->getInboundUrl(self::SOURCE, $inbound->getToken()));

        foreach ($toSiren as $endpoint) {
            if (self::normalize($endpoint['url']) === $url) {
                return $endpoint['status'] === 'disabled' ? ProbeFinding::broken(self::DISABLED) : ProbeFinding::ok();
            }
        }

        return ProbeFinding::broken(self::GONE);
    }

    /** The start every Siren address for Stripe deliveries shares. */
    protected function sirenPrefix(): string
    {
        $marker = 'token';

        return substr(self::normalize($this->urls->getInboundUrl(self::SOURCE, $marker)), 0, -strlen($marker));
    }

    protected static function normalize(string $url): string
    {
        return strtolower(rtrim(trim($url), '/'));
    }
}
