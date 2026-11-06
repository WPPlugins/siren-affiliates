<?php

namespace Siren\Commerce\Models;

use DateTime;
use InvalidArgumentException;
use Siren\Core\Services\OccurredAtContext;

/**
 * What a store reported about one of its customers.
 *
 * It never holds the email itself. The integration that read the email
 * hashes it at once under the org's key, and only the hash and the key's id
 * travel. The name is the one the store reported, for the merchant's eyes.
 *
 * A WordPress account is named under the `wordpress` integration by its user
 * id, whatever plugin it bought through. A guest is named under the store
 * plugin that took the order, such as `wc`, by the store's customer id when
 * it has one, and otherwise by the email hash alone.
 */
final class CustomerFact
{
    /** The integration id a WordPress account goes by. */
    public const WORDPRESS = 'wordpress';

    /** The longest name kept. */
    public const NAME_LENGTH = 191;

    private DateTime $changedAt;

    /**
     * @param string $integration The integration's own id, such as `wordpress`, `wc` or `stripe`.
     * @param string|null $platformId The store's id for the customer, or null for a guest known only by email.
     * @param string|null $emailHash The keyed hash of the email, or null when the store named none or no key was at hand.
     * @param string|null $emailKeyId The key that made the hash.
     * @param string|null $name The name the store reported, or null when it named none.
     * @param int|null $opportunityId The shopper's opportunity when the store saw them in a tracked session, such as a checkout or a sign-in. On a site that forwards to Siren Cloud it is `0`, the stand-in the forwarder swaps for the shopper's tracking token.
     * @param int|null $propertyId The store's Property, or null to take the Property the event arrived for.
     * @param DateTime|null $changedAt When the store made the change. Defaults to now, or to the
     *                             time of a replayed event (see {@see OccurredAtContext::recordNow()}).
     */
    public function __construct(
        private string $integration,
        private ?string $platformId,
        private ?string $emailHash = null,
        private ?string $emailKeyId = null,
        private ?string $name = null,
        private ?int $opportunityId = null,
        private ?int $propertyId = null,
        ?DateTime $changedAt = null
    ) {
        $this->integration = strtolower(trim($this->integration));
        $this->platformId = self::textOrNull($this->platformId);
        $this->emailHash = self::textOrNull($this->emailHash);
        $this->emailKeyId = $this->emailHash === null ? null : self::textOrNull($this->emailKeyId);
        $this->name = self::textOrNull($this->name);

        if ($this->name !== null) {
            $this->name = mb_substr($this->name, 0, self::NAME_LENGTH);
        }

        if ($this->opportunityId !== null && $this->opportunityId < 0) {
            $this->opportunityId = null;
        }

        if (preg_match('/^[a-z0-9_-]{1,50}\z/', $this->integration) !== 1) {
            throw new InvalidArgumentException('A customer fact names its integration by a short id, such as wc.');
        }

        if ($this->emailHash !== null && preg_match('/^[a-f0-9]{64}\z/', $this->emailHash) !== 1) {
            throw new InvalidArgumentException('A customer fact carries an email hash, never an email.');
        }

        $this->changedAt = $changedAt ?? OccurredAtContext::recordNow();
    }

    public function getIntegration(): string
    {
        return $this->integration;
    }

    public function getPlatformId(): ?string
    {
        return $this->platformId;
    }

    public function getEmailHash(): ?string
    {
        return $this->emailHash;
    }

    public function getEmailKeyId(): ?string
    {
        return $this->emailKeyId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getPropertyId(): ?int
    {
        return $this->propertyId;
    }

    public function getChangedAt(): DateTime
    {
        return $this->changedAt;
    }

    /**
     * Whether the fact names anyone: a store id or an email hash.
     */
    public function namesSomeone(): bool
    {
        return $this->platformId !== null || $this->emailHash !== null;
    }

    public function withPropertyId(int $propertyId): self
    {
        $fact = clone $this;
        $fact->propertyId = $propertyId;

        return $fact;
    }

    private static function textOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
