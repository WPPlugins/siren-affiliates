<?php

namespace Siren\Customers\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Traits\WithStoreIdentity;

/**
 * One store's knowledge of a customer: an account, a store customer, or a
 * guest known only by email, at one Property, in one integration.
 *
 * It carries the columns every identity shares (see
 * {@see \Siren\StoreRecords\Core\Support\StoreIdentityFields}) and these:
 *
 * - **The email hash.** An HMAC of the trimmed, lower-cased email under the
 *   org's own key, never the email itself, with the id of the key that made
 *   it so the key can change without losing matches.
 * - **The name** the store last reported, for the merchant's eyes only. It
 *   never goes into notes, webhooks, logs or the collaborator portal.
 * - **When Siren last saw it,** which retention runs on.
 *
 * A guest has no store id, so among the store's live guest identities the
 * email hash is the key: one guest who buys twice is one identity. An
 * account's hash isn't unique, because a guest and an account with the same
 * email are two identities and a strong suggestion.
 */
final class CustomerIdentity implements StoreIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithStoreIdentity;

    /** The column a guest identity is matched by at its store. */
    public const MATCH_COLUMNS = ['emailHash'];

    /** A hex HMAC-SHA256. */
    public const EMAIL_HASH_LENGTH = 64;

    /** The longest key id. */
    public const EMAIL_KEY_ID_LENGTH = 32;

    /** The longest name kept. A longer one is cut. */
    public const NAME_LENGTH = 191;

    /**
     * @param int $customerId The Siren customer.
     * @param string $emailHash The keyed hash of the email, or empty when the store named none.
     * @param string $emailKeyId The key that made the hash, or empty with no hash.
     * @param string $name The name the store last reported, or empty.
     * @param DateTime|null $lastSeenAt When a sale, sign-in or store event last named this identity.
     * @param int $propertyId The Property, or 0 on a standalone install.
     * @param string $integration The integration's own id.
     * @param string|null $platformId The store's id for the customer, or null for a guest.
     * @param bool $deleted Whether the store deleted the customer.
     * @param DateTime|null $modifiedDate When the store last changed the customer.
     */
    public function __construct(
        int $id,
        protected int $customerId,
        protected string $emailHash,
        protected string $emailKeyId,
        protected string $name,
        protected ?DateTime $lastSeenAt,
        int $propertyId,
        string $integration,
        ?string $platformId,
        bool $deleted,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->propertyId = $propertyId;
        $this->integration = $integration;
        $this->platformId = $platformId;
        $this->deleted = $deleted;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getRecordId(): int
    {
        return $this->customerId;
    }

    public function getEmailHash(): string
    {
        return $this->emailHash;
    }

    public function getEmailKeyId(): string
    {
        return $this->emailKeyId;
    }

    public function hasEmail(): bool
    {
        return $this->emailHash !== '';
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLastSeenAt(): ?DateTime
    {
        return $this->lastSeenAt;
    }

    /**
     * Whether the store knows this customer only by email.
     */
    public function isGuest(): bool
    {
        return $this->platformId === null;
    }

    /**
     * A guest is matched by its email hash. An account claims nothing at its
     * store, because its hash may be shared with a guest identity.
     *
     * @inheritDoc
     */
    public function getMatchValues(): array
    {
        return $this->isGuest() && $this->emailHash !== '' ? ['emailHash' => $this->emailHash] : [];
    }
}
