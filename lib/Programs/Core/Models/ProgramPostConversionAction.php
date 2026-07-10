<?php

namespace Siren\Programs\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Junction row binding a {@see Program} to a registered post-conversion action strategy.
 *
 * Stored as `(programId, actionType)` in the `program_post_conversion_actions` table with a
 * UNIQUE index on the pair, so each action type can be bound to a program at most once. Recipe
 * import relies on this — a delete-then-rewrite would otherwise be able to leave duplicates
 * and the dispatcher would fire the same strategy twice. The action type is the string id of
 * a {@see \Siren\Programs\Core\Interfaces\PostConversionActionStrategy} that the dispatcher
 * resolves at runtime. Concrete strategies persist their own structured config in their own
 * datastores if they need any — this junction does not carry args.
 */
final class ProgramPostConversionAction implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $programId;
    protected string $actionType;

    public function __construct(int $id, int $programId, string $actionType)
    {
        $this->id = $id;
        $this->programId = $programId;
        $this->actionType = $actionType;
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    /**
     * Looked up against {@see \Siren\Programs\Service\Services\PostConversionActionStrategyProvider}
     * at dispatch time.
     */
    public function getActionType(): string
    {
        return $this->actionType;
    }
}
