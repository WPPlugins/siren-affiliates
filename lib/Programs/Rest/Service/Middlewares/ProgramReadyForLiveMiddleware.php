<?php

namespace Siren\Programs\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Exceptions\ProgramStatusNotAllowedException;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Service\Services\ProgramStatusGuard;

/**
 * The create and update routes' answer from ProgramStatusGuard. It holds no
 * rules of its own.
 *
 * - ProgramNotReadyException: 422 with context
 *   `['type' => 'PROGRAM_NOT_READY', 'missing' => [...]]`, the keys in step
 *   order, so the editor can open the first unfinished step.
 * - ProgramStatusNotAllowedException: 422 with context
 *   `['type' => 'STATUS_NOT_ALLOWED', 'from' => ..., 'to' => ...]`.
 * - RecordNotFoundException: 404.
 * - DatastoreErrorException: logged with a message that names
 *   `program <id> ` and the route, then 500 with context
 *   `['type' => 'PROGRAM_READINESS_UNREADABLE']`. The save never goes through.
 *
 * CreateNewProgram runs it last among its middleware, after the auth,
 * capability and record checks, so a caller who may not save learns nothing
 * from it, and after ValidationMiddleware, so every value sent is checked
 * first, draft or not. A create holds no lock, since no other save can name
 * the program yet.
 *
 * UpdateProgram does not list it as middleware. It calls check() first
 * inside its ProgramSaveLock and its unit of work, after every middleware
 * has run, and hands the read to ProgramStatusWriter::write(). Middleware
 * runs before the lock is taken, and on WordPress in the permission callback,
 * so a read made there could be stale by the time the save writes.
 *
 * CreateNewProgram requires only `name`. It checks `units`, `incentiveType`,
 * `incentiveResolverType` and `engagementTypes` when they are sent, so a
 * draft can be created with a name alone and an unready live create is
 * answered with `missing`. Both routes take their status values from
 * ProgramStatusProvider and validate `setupProgress` against
 * SaveProgramSetupProgress::STEP_KEYS.
 */
class ProgramReadyForLiveMiddleware implements Middleware
{
    public function __construct(
        protected ProgramStatusGuard $guard,
        protected LoggerStrategy $logger,
        protected ?int $programId
    ) {
    }

    /**
     * Runs check() and keeps nothing, for the create route.
     *
     * @throws RestException
     */
    public function process(Request $request): void
    {
        $this->check($request);
    }

    /**
     * Asks the guard about this save and answers its refusals as above.
     *
     * @return ProgramStatusRead|null What the guard read about the stored program, or null for a create.
     * @throws RestException
     */
    public function check(Request $request): ?ProgramStatusRead
    {
        try {
            return $this->guard->assertCanSave($this->programId, $request->getParams());
        } catch (ProgramNotReadyException $e) {
            throw new RestException(\esc_html($e->getMessage()), ['type' => 'PROGRAM_NOT_READY', 'missing' => $e->getMissing()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        } catch (ProgramStatusNotAllowedException $e) {
            throw new RestException(\esc_html($e->getMessage()), ['type' => 'STATUS_NOT_ALLOWED', 'from' => $e->getFrom(), 'to' => $e->getTo()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        } catch (RecordNotFoundException $e) {
            throw new RestException('No record found with that ID.', [], 404);
        } catch (DatastoreErrorException $e) {
            // A save that can't be checked never goes through.
            $this->logger->logException(
                $e,
                sprintf('The status check of program %s could not read what it needs, so the %s was refused.', $this->programId ?? '(new)', $this->programId === null ? 'create' : 'update'),
                ['programId' => $this->programId]
            );

            throw new RestException('The program could not be checked, so nothing was saved.', ['type' => 'PROGRAM_READINESS_UNREADABLE'], 500);
        }
    }
}
