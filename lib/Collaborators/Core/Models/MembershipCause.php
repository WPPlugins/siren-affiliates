<?php

namespace Siren\Collaborators\Core\Models;

use Siren\Collaborators\Core\Enums\MembershipSource;

/**
 * Who or what started or ended a membership: its source, and the record of
 * that source when it has one, such as the member who acted or the enroller
 * that fired.
 *
 * A path that adds or removes people names its cause, and the ledger keeps
 * it on the hold it opens or ends.
 *
 * A cause can also name the member who set it off when that member is not
 * its record, such as the member who applied a recipe. No hold stores that
 * member. Only the events a kind raises name them, as the group member
 * events have always named the member who applied a recipe.
 */
final class MembershipCause
{
    public function __construct(
        public readonly MembershipSource $source,
        public readonly ?int $sourceId = null,
        public readonly ?int $depth = null,
        public readonly ?int $actingMemberId = null
    ) {
    }

    /** A member of the organization. Null when no member is signed in, as for an API key. */
    public static function person(?int $memberId): self
    {
        return new self(MembershipSource::Person, $memberId);
    }

    /** A form, by id where the form has one. */
    public static function form(?int $formId = null): self
    {
        return new self(MembershipSource::Form, $formId);
    }

    /**
     * A recipe being applied. Recipes are not stored records, so it names no
     * record. $actingMemberId is the member who applied it, when one did.
     */
    public static function recipe(?int $recipeId = null, ?int $actingMemberId = null): self
    {
        return new self(MembershipSource::Recipe, $recipeId, null, $actingMemberId);
    }

    public static function enroller(int $enrollerId, ?int $depth = null): self
    {
        return new self(MembershipSource::Enroller, $enrollerId, $depth);
    }

    /**
     * A manager deleting an enroller and choosing to take out the people it
     * holds (slice 32). The enroller is the source, so the end belongs to
     * its membership, and $memberId is the member who chose. No depth: a
     * manager's choice starts no chain.
     */
    public static function enrollerDeleted(int $enrollerId, ?int $memberId): self
    {
        return new self(MembershipSource::Enroller, $enrollerId, null, $memberId);
    }

    public static function migration(): self
    {
        return new self(MembershipSource::Migration);
    }

    public static function unknown(): self
    {
        return new self(MembershipSource::Unknown);
    }

    /** The end of a hold whose add failed before it wrote the row. */
    public static function failed(): self
    {
        return new self(MembershipSource::Failed);
    }

    /**
     * The member who acted: the member a person cause names, or the member
     * a cause of another source was given, such as the member who applied a
     * recipe. Null when no member acted.
     */
    public function actingMember(): ?int
    {
        return $this->source === MembershipSource::Person ? $this->sourceId : $this->actingMemberId;
    }

    /**
     * The cause as one string, "source:sourceId", with an empty id when
     * there is none. The depth and the acting member are left out: the same
     * enroller acting at two depths is one holder, and so is one recipe
     * applied by two members. Holds use it to keep one open hold per cause.
     */
    public function key(): string
    {
        return $this->source->value . ':' . ($this->sourceId ?? '');
    }
}
