<?php

namespace Siren\Inbound\Core\Enums;

/**
 * The two modes an inbound connection runs in.
 *
 * A live connection turns verified deliveries into sales, renewals, and
 * refunds. A test connection only checks and records them as test events
 * ({@see \Siren\Inbound\Core\Models\InboundTestDelivery}), so a merchant can try
 * an integration with their platform's test mode without creating anything
 * that is owed, paid, reported, or billed.
 *
 * Each mode has its own endpoint token and signing secret, so the two never
 * share a URL or a secret.
 */
final class InboundMode
{
    public const LIVE = 'live';
    public const TEST = 'test';

    /**
     * @return list<string>
     */
    public static function getValues(): array
    {
        return [self::LIVE, self::TEST];
    }

    /**
     * Whether the value names a known mode.
     *
     * @param mixed $value
     * @return bool
     */
    public static function isValid($value): bool
    {
        return in_array($value, self::getValues(), true);
    }
}
