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
 * - **Two account facts,** as the store last said them on a sale it
 *   forwarded to Siren Cloud: whether the customer holds an account there
 *   ({@see holdsAccount()}) and whether it is the store's staff
 *   ({@see isStaff()}).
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

    /** The column that keeps {@see holdsAccount()}: 1, 0, or null for "can't tell". */
    public const HOLDS_ACCOUNT_COLUMN = 'holdsAccount';

    /** The column that keeps {@see isStaff()}: 1, 0, or null for "can't tell". */
    public const STAFF_COLUMN = 'staff';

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
     * @param bool|null $holdsAccount Whether the store's last forwarded sale said the customer holds an account there, null for "can't tell".
     * @param bool|null $staff Whether the store's last forwarded sale said the customer is its staff, null for "can't tell".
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
        ?DateTime $modifiedDate = null,
        protected ?bool $holdsAccount = null,
        protected ?bool $staff = null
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
     * Whether the customer holds an account at the store, an id the shopper
     * signs in to that stays the same from order to order, as the last sale
     * the store forwarded for this identity said it. Null when the store
     * can't tell: no forwarded sale with the fact has named this identity
     * yet, or the last one came from a sender that does not say. Only Siren
     * Cloud keeps it. A standalone store keeps null here.
     */
    public function holdsAccount(): ?bool
    {
        return $this->holdsAccount;
    }

    /**
     * Whether the customer's account is one of the store's own staff, as the
     * last sale the store forwarded for this identity said it. Null when the
     * store can't tell, as for {@see holdsAccount()}. Only Siren Cloud keeps
     * it. A standalone store reads its accounts' roles itself and keeps null
     * here.
     */
    public function isStaff(): ?bool
    {
        return $this->staff;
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
