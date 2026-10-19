<?php

namespace Siren\Inbound\Core\Models;

use Siren\Inbound\Core\Enums\InboundMode;

/**
 * An org's connection settings for a single inbound webhook source.
 *
 * Backed by rows in the org-scoped configs table
 * (type 'inbound', subtype {sourceSlug}, keys 'token' / 'signingSecret'):
 *
 * - token: random identifier embedded in the org's webhook URL. Stable across
 *   secret rotations so the URL pasted into the external platform keeps working.
 * - signingSecret: the platform-issued secret used to verify webhook signatures.
 *
 * A source that supports test mode can hold a second, separate connection
 * for it, with its own token and secret (keys 'testToken' /
 * 'testSigningSecret'). {@see self::getMode()} says which one this is.
 *
 * @see \Siren\Inbound\Service\Services\InboundConnectionService
 */
final class InboundConnection
{
    protected string $sourceSlug;
    protected string $token;
    protected string $signingSecret;
    protected string $mode;

    /**
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $token The per-org endpoint token.
     * @param string $signingSecret The signing secret for the source.
     * @param string $mode The connection's mode, one of the InboundMode constants.
     */
    public function __construct(string $sourceSlug, string $token, string $signingSecret, string $mode = InboundMode::LIVE)
    {
        $this->sourceSlug = $sourceSlug;
        $this->token = $token;
        $this->signingSecret = $signingSecret;
        $this->mode = $mode;
    }

    /**
     * Gets the connection's mode.
     *
     * @return string One of the InboundMode constants.
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Whether this is a test-mode connection, whose deliveries are only recorded as test events.
     *
     * @return bool
     */
    public function isTest(): bool
    {
        return $this->mode === InboundMode::TEST;
    }

    /**
     * Gets the inbound source slug.
     *
     * @return string
     */
    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
    }

    /**
     * Gets the per-org endpoint token.
     *
     * @return string
     */
    public function getToken(): string
    {
        return $this->token;
    }

    /**
     * Gets the signing secret.
     *
     * @return string
     */
    public function getSigningSecret(): string
    {
        return $this->signingSecret;
    }

    /**
     * Gets a masked preview of the signing secret, safe to return to the dashboard.
     *
     * @return string|null Last four characters prefixed with bullets, or null when no secret is set.
     */
    public function getSecretPreview(): ?string
    {
        if ($this->signingSecret === '') {
            return null;
        }

        return '••••' . substr($this->signingSecret, -4);
    }
}
