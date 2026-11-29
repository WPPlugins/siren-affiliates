<?php

namespace Siren\Programs\Service\Rest\Events;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Framework\Abstracts\ModelRestActionEvent;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;

/**
 * Raised by the program routes after they answer.
 *
 * It also says whether the program had gone live before the request, so the
 * webhook listeners can stay quiet about a draft. UpdateProgram sets it from
 * ProgramStatusGuard's read, inside its lock. Every other route leaves it
 * true, the answer for a program nobody can tell about.
 *
 * It also says whether a bulk request raised it. ProgramBulkAction passes
 * `$bulk` true, and every single-program route leaves it false. A listener
 * that must tell a bulk request from a single save reads isBulk(), never the
 * request's `ids`: BulkIdsMiddleware empties `ids` it can't find, so an empty
 * or missing `ids` doesn't prove a single save, and a stray `ids` on a single
 * update doesn't make it a bulk one.
 */
class ProgramActionEvent extends ModelRestActionEvent
{
    protected static string $model = Program::class;
    protected ?int $programId = null;

    public function __construct(
        string $action,
        Request $request,
        Response $response,
        protected readonly bool $liveBefore = true,
        protected readonly bool $bulk = false,
        protected readonly ?int $actorId = null,
        protected readonly bool $actorProvided = false
    )
    {
        parent::__construct($action, $request, $response);
    }

    /** The stored actor for work that runs after its request, or null for the system. */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /** Whether the event carries a stored actor instead of reading the current request. */
    public function hasActorId(): bool
    {
        return $this->actorProvided;
    }

    /**
     * Whether the program had gone live before this request.
     */
    public function wasLiveBefore(): bool
    {
        return $this->liveBefore;
    }

    /**
     * Whether ProgramBulkAction raised this event.
     */
    public function isBulk(): bool
    {
        return $this->bulk;
    }

    /**
     * Whether this event comes from a single-program save: a Create or an
     * Update that ProgramBulkAction did not raise. Every listener that writes
     * a program's settings or bindings acts only when this is true, so a
     * read, a delete or a bulk action carrying settings in its request writes
     * nothing.
     */
    public function isSingleSave(): bool
    {
        return in_array($this->getAction(), [ActionTypes::Create, ActionTypes::Update], true) && !$this->bulk;
    }

    /**
     * Gets the program ID.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        if(!$this->programId) {
            if($this->getAction() === ActionTypes::Create) {
                $this->programId = (int)Arr::get($this->response->getJson(), 'id');
            }else{
                $this->programId = (int) $this->getRequest()->getParam('id');
            }
        }

        return $this->programId;
    }
}
