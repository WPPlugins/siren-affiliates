<?php

namespace Siren\Core\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

/**
 * The request params of one write route that name other records, and the
 * datastore each one has to exist in.
 *
 * A route declares the params it knows about. Features that add their own
 * params to that route (collaborator groups add `collaboratorGroupId` to the
 * program and distributor routes) add theirs by listening for
 * {@see \Siren\Core\Core\Events\ReferencedRecordRulesInitiated}.
 *
 * @see \Siren\Core\Service\Middlewares\ReferencedRecordsMiddleware
 */
class ReferencedRecordRules
{
    /** @var array<string, array{datastore: DatastoreHasPrimaryKey, extract: (callable(mixed): array<mixed>)|null, required: bool}> */
    private array $rules = [];

    /**
     * @param class-string|string $subject What the route writes, usually the model class.
     */
    public function __construct(private readonly string $subject)
    {
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * Declares that $param holds the id, or a list of ids, of records in $datastore.
     *
     * @param (callable(mixed): array<mixed>)|null $extract Pulls the ids out of a
     *        param that is not a plain id or list of ids, such as a list of
     *        `{collaboratorId, metadata}` entries.
     * @param bool $required True when the route cannot run without this id. A
     *        missing, empty, or zero value is then refused, where an optional
     *        param treats those as "clear the binding".
     */
    public function add(
        string $param,
        DatastoreHasPrimaryKey $datastore,
        ?callable $extract = null,
        bool $required = false
    ): self {
        $this->rules[$param] = ['datastore' => $datastore, 'extract' => $extract, 'required' => $required];

        return $this;
    }

    /**
     * @return array<string, array{datastore: DatastoreHasPrimaryKey, extract: (callable(mixed): array<mixed>)|null, required: bool}>
     */
    public function all(): array
    {
        return $this->rules;
    }
}
