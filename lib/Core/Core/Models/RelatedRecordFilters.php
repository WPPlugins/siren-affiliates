<?php

namespace Siren\Core\Core\Models;

/**
 * The params of one list route that narrow it to the records related to
 * another record, such as `?distributorId=` on the collaborator list.
 *
 * Each param maps to a lookup that takes the other record's id and returns
 * the ids of the listed records related to it. The list route ships in every
 * edition. The feature that owns the relation, which a lower edition may not
 * ship, adds its param by listening for
 * {@see \Siren\Core\Core\Events\RelatedRecordFiltersInitiated}.
 *
 * @see \Siren\Core\Service\Services\RelatedRecordFilterService
 */
class RelatedRecordFilters
{
    /** @var array<string, callable(int): array<int>> */
    private array $lookups = [];

    /** @var array<string, callable(int): array<int>> */
    protected array $exclusions = [];

    /**
     * @param class-string|string $subject What the route lists, usually the model class.
     */
    public function __construct(private readonly string $subject)
    {
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * Declares that $param narrows the list to the ids $lookup returns for the
     * param's value.
     *
     * @param callable(int): array<int> $lookup May throw RecordNotFoundException
     *        when the other record is missing, which lists nothing.
     */
    public function add(string $param, callable $lookup): self
    {
        unset($this->exclusions[$param]);
        $this->lookups[$param] = $lookup;

        return $this;
    }

    /**
     * @return array<string, callable(int): array<int>>
     */
    public function all(): array
    {
        return $this->lookups;
    }

    /**
     * Declares that $param leaves out of the list the ids $lookup returns for
     * the param's value (packet S15-P15). The list then holds every record
     * it would hold without the param, but those. An empty answer leaves out
     * nothing. A param is either an exclusion or a lookup, never both: the
     * later call wins.
     *
     * @param callable(int): array<int> $lookup
     */
    public function exclude(string $param, callable $lookup): self
    {
        unset($this->lookups[$param]);
        $this->exclusions[$param] = $lookup;

        return $this;
    }

    /**
     * @return array<string, callable(int): array<int>> The exclusions, by param.
     */
    public function exclusions(): array
    {
        return $this->exclusions;
    }
}
