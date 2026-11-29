<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Core\Support\DuplicateKeyError;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Exceptions\TrackingCodeTakenException;
use Siren\Collaborators\Core\Models\Alias;
use Siren\EventForwarding\Core\Services\ForwardedBinding;

/**
 * Gives a collaborator a tracking code, and keeps each code with one holder.
 *
 * The rules:
 *
 * - A tracking code has one holder within an organization. Codes ignore
 *   upper and lower case, because the column that stores them does and every
 *   lookup always has: `ABC` and `abc` are one code.
 * - A collaborator keeps every code they have held. Changing a code adds the
 *   new one and leaves the old one in place, so links already shared under
 *   the old code keep crediting the same person. The newest code is the one
 *   shown as current.
 * - A code that anyone has held is never given to someone else.
 */
class TrackingCodeService
{
    public const TYPE = 'tracking';

    protected CollaboratorAliasesDatastore $aliases;
    protected DateFormatterService $dateFormatter;

    public function __construct(CollaboratorAliasesDatastore $aliases, DateFormatterService $dateFormatter)
    {
        $this->aliases = $aliases;
        $this->dateFormatter = $dateFormatter;
    }

    /**
     * The collaborator who holds a code, or null when nobody does.
     *
     * @throws DatastoreErrorException
     */
    public function holderOf(string $code): ?int
    {
        try {
            return $this->aliases->getAliasByCode($code, self::TYPE)->getCollaboratorId();
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Whether a collaborator may take a code: nobody holds it, or they do.
     *
     * @throws DatastoreErrorException
     */
    public function isAvailableTo(string $code, ?int $collaboratorId): bool
    {
        $holder = $this->holderOf($code);

        return $holder === null || ($collaboratorId !== null && $holder === $collaboratorId);
    }

    /**
     * Makes a code the collaborator's current tracking code.
     *
     * @param bool $replaceExisting Drop the codes the collaborator holds now. Used when a
     *        collaborator is created with a chosen code, to remove the code that was
     *        generated for them a moment earlier and never shown to anyone.
     * @throws TrackingCodeTakenException When another collaborator holds the code.
     * @throws DatastoreErrorException
     */
    public function assign(int $collaboratorId, string $code, bool $replaceExisting = false): void
    {
        $holder = $this->holderOf($code);

        if ($holder !== null && $holder !== $collaboratorId) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- callers catch it and write their own message, so this message never reaches output.
            throw new TrackingCodeTakenException($code);
        }

        $current = $this->currentAlias($collaboratorId);
        // A code a connected site made or brought along keeps its site's
        // namespace when its holder changes only its case.
        $type = self::TYPE;

        if (!$replaceExisting && $current !== null && $current->getCode() === $code) {
            return;
        }

        if ($replaceExisting) {
            $this->deleteHeld($collaboratorId);
            $current = null;
        } elseif ($holder === $collaboratorId) {
            // Going back to a code they held before, or changing only its
            // case. Remove the old row so the code is written once.
            $type = $this->deleteHeld($collaboratorId, $code) ?? self::TYPE;
            $current = $this->currentAlias($collaboratorId);
        }

        // The current code is the newest one, so the new row must be dated
        // after the row it replaces even when both are written in one second.
        // The column keeps whole seconds, so compare whole seconds. A stored
        // date is always earlier than "now" by its dropped fraction, and a
        // comparison that keeps the fraction lets both rows land on one second.
        $issued = new DateTime();

        if ($current !== null && $current->getIssuedDate()->getTimestamp() >= $issued->getTimestamp()) {
            $issued = (clone $current->getIssuedDate())->modify('+1 second');
        }

        try {
            $this->aliases->create([
                'collaboratorId' => $collaboratorId,
                'code' => $code,
                'type' => $type,
                'dateIssued' => $this->dateFormatter->getDateStringOrNull($issued),
            ]);
        } catch (DuplicateEntryException $e) {
            // Someone took the code between the check above and this write.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- callers catch it and write their own message, so this message never reaches output.
            throw new TrackingCodeTakenException($code);
        } catch (DatastoreErrorException $e) {
            // The same, found by the database: both requests passed every
            // look and the index refused the second insert.
            if (DuplicateKeyError::matches($e)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- callers catch it and write their own message, so this message never reaches output.
                throw new TrackingCodeTakenException($code);
            }

            throw $e;
        }
    }

    /**
     * The collaborator's current tracking code, the newest one they hold, or
     * null when they hold none.
     *
     * @throws DatastoreErrorException
     */
    public function currentCodeOf(int $collaboratorId): ?string
    {
        return $this->currentAlias($collaboratorId)?->getCode();
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function currentAlias(int $collaboratorId): ?Alias
    {
        try {
            return $this->aliases->getAliasForCollaborator($collaboratorId, self::TYPE);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * Deletes the collaborator's tracking codes, or one of them, in every
     * namespace: a connected site's `tracking@property:5` as well as the
     * plain type. Returns the type the deleted code was held under, or null
     * when nothing matched.
     *
     * @throws DatastoreErrorException
     */
    protected function deleteHeld(int $collaboratorId, ?string $code = null): ?string
    {
        $clauses = [['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]];

        if ($code !== null) {
            $clauses[] = ['column' => 'code', 'operator' => '=', 'value' => $code];
        }

        /** @var Alias[] $held */
        $held = $this->aliases->where([
            ['type' => 'AND', 'clauses' => $clauses],
            ForwardedBinding::anyPropertyGroup('type', self::TYPE),
        ]);
        $types = array_values(array_unique(array_map(fn(Alias $alias) => $alias->getType(), $held)));

        foreach ($types as $type) {
            $this->deleteWhere([...$clauses, ['column' => 'type', 'operator' => '=', 'value' => $type]]);
        }

        return $types[0] ?? null;
    }

    /**
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @throws DatastoreErrorException
     */
    protected function deleteWhere(array $conditions): void
    {
        /** @phpstan-ignore argument.type (deleteWhere interface uses loose array typing; runtime accepts this format) */
        $this->aliases->deleteWhere($conditions);
    }
}
