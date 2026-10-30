<?php

namespace Siren\StoreRecords\Core\Interfaces;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;

/**
 * One store's copy of a Siren record: a coupon at one WooCommerce store, say.
 *
 * Every kind's identity model implements this, so the parts every kind
 * shares can read any of them. See
 * {@see \Siren\StoreRecords\Core\Support\StoreIdentityFields} for what each
 * field holds.
 */
interface StoreIdentity extends DataModel, HasSingleIntIdentity
{
    /**
     * The Siren record this identity belongs to, such as the coupon's id.
     */
    public function getRecordId(): int;

    /**
     * The Property, or 0 on a standalone install or for every Property.
     */
    public function getPropertyId(): int;

    /**
     * The integration's own id, or empty for every integration.
     */
    public function getIntegration(): string;

    /**
     * The store's own id for its copy, or null when Siren doesn't know it yet.
     */
    public function getPlatformId(): ?string;

    /**
     * Whether the store deleted or trashed its copy. A restore clears it.
     */
    public function isDeleted(): bool;

    /**
     * When the store last changed its copy, as its event reported it.
     */
    public function getModifiedDate(): DateTime;

    public function getCreatedDate(): DateTime;

    /**
     * The values this identity is matched by, keyed by column, such as a
     * coupon's code and binding code. Empty values are left out.
     *
     * @return array<string, string>
     */
    public function getMatchValues(): array;
}
