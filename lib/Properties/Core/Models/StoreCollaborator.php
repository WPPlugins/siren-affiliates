<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A collaborator's association with one connected store, the Property it is.
 *
 * It is the only thing that makes a collaborator a store's own: the store
 * works with that collaborator's records, and nobody else's. Enrollment in a
 * program, even one that runs on the store, never makes one. A product's
 * owners and a coupon code's holder need none: the store may also name a
 * collaborator enrolled in a program that runs on it, and who earns is up to
 * those programs. A row records how the association came about, as one of
 * the SOURCE_* constants, and only Cloud writes it: when the store signs the
 * collaborator up, when the store's migration brings them, or when an
 * organization admin links them from the dashboard. A store has no route that
 * writes it.
 *
 * A migration that brings someone whose email another collaborator in the
 * organization already has can't tie the store to that collaborator. It
 * creates a separate record for the store instead, and the row names the
 * existing collaborator the record waits to merge into. The record merges
 * only when the person confirms from the email Siren sends them.
 */
final class StoreCollaborator implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /** The store signed the collaborator up. */
    public const SOURCE_SIGNUP = 'signup';

    /** The store's migration brought the collaborator to Cloud. */
    public const SOURCE_MIGRATION = 'migration';

    /** An organization admin linked the collaborator to the store. */
    public const SOURCE_DASHBOARD = 'dashboard';

    public const SOURCES = [self::SOURCE_SIGNUP, self::SOURCE_MIGRATION, self::SOURCE_DASHBOARD];

    public function __construct(
        int $id,
        protected int $collaboratorId,
        protected int $propertyId,
        protected string $source,
        ?DateTime $createdDate = null,
        protected ?int $mergeInto = null,
        protected ?string $email = null,
        protected ?DateTime $confirmationSentAt = null,
        protected ?DateTime $moveEmailSentAt = null,
        protected ?DateTime $moveEmailDueAt = null,
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    /** How the association came about, one of the SOURCE_* constants. */
    public function getSource(): string
    {
        return $this->source;
    }

    /**
     * The existing collaborator this store's record waits to merge into,
     * once the person confirms. Null when it waits for nothing.
     */
    public function getMergeInto(): ?int
    {
        return $this->mergeInto;
    }

    /**
     * The address the store's migration brought, kept while its record
     * waits to merge, because the record itself carries a placeholder.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * When Siren last emailed the person to confirm this held record, for a
     * record a sign-up brought. Null when it hasn't.
     */
    public function getConfirmationSentAt(): ?DateTime
    {
        return $this->confirmationSentAt;
    }

    /**
     * When Siren last emailed the person that the store's affiliate program
     * moved to Siren Cloud, for a record the store's migration brought. Null
     * when it hasn't.
     */
    public function getMoveEmailSentAt(): ?DateTime
    {
        return $this->moveEmailSentAt;
    }

    /**
     * When Siren next owes the person word of the store's move, for a record
     * the store's migration created. Null when nothing is owed, which is
     * every record that came before Siren kept this, so those are never
     * emailed on their own.
     */
    public function getMoveEmailDueAt(): ?DateTime
    {
        return $this->moveEmailDueAt;
    }
}
