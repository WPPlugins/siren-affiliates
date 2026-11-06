<?php

namespace Siren\Inbound\Core\Models;

use Siren\Inbound\Core\Enums\InboundMode;

/**
 * A Property's connection settings for a single inbound webhook source.
 *
 * Backed by a row in the org-scoped inbound connections table
 * ({@see InboundConnectionRecord}):
 *
 * - token: random identifier embedded in the connection's webhook URL. Stable
 *   across secret rotations so the URL pasted into the external platform keeps
 *   working.
 * - signingSecret: the platform-issued secret used to verify webhook signatures.
 *
 * A source that supports test mode can hold a second, separate connection
 * for it, with its own token and secret. {@see self::getMode()} says which one
 * this is. {@see self::getPropertyId()} says which Property it belongs to.
 *
 * @see \Siren\Inbound\Service\Services\InboundConnectionService
 */
final class InboundConnection
{
    protected string $sourceSlug;
    protected string $token;
    protected string $signingSecret;
    protected string $mode;
    protected ?int $propertyId;
    protected ?int $id;

    /**
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $token The endpoint token.
     * @param string $signingSecret The signing secret for the source.
     * @param string $mode The connection's mode, one of the InboundMode constants.
     * @param int|null $propertyId The Property the connection belongs to.
     * @param int|null $id The connection's stored row, or null for a connection built without one.
     */
    public function __construct(string $sourceSlug, string $token, string $signingSecret, string $mode = InboundMode::LIVE, ?int $propertyId = null, ?int $id = null)
    {
        $this->id = $id;
        $this->propertyId = $propertyId;
        $this->sourceSlug = $sourceSlug;
        $this->token = $token;
        $this->signingSecret = $signingSecret;
        $this->mode = $mode;
    }

    /**
     * The Property the connection belongs to, or null for a connection built without one.
     *
     * @return int|null
     */
    public function getPropertyId(): ?int
    {
        return $this->propertyId;
    }

    /**
     * The connection's stored row. A disconnect deletes the row, so a later
     * reconnect has another id, and nothing kept under the old one carries
     * over.
     *
     * @return int|null Null for a connection built without one.
     */
    public function getId(): ?int
    {
        return $this->id;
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
     * Gets the endpoint token.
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
