<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Service\Services\OwnerScopeService;

/**
 * Binds a by-id route to the record's owner for owner-bound sessions.
 *
 * The type-level authorization middleware only proves the session may read
 * that kind of record. This middleware runs after it and proves the session
 * may read THIS record: an org-wide session passes, an owner-bound session
 * passes only when the record belongs to its own collaborator.
 *
 * A record that belongs to someone else answers exactly like a record that
 * does not exist (404, same body), so an owner-bound session cannot learn
 * which ids are in use.
 *
 * The owner resolver receives the request and returns the id of the
 * collaborator that owns the requested record. It may throw
 * RecordNotFoundException when the record is missing.
 *
 * @see OwnerAccessMiddlewareFactory The way controllers build this.
 * @see OwnerScopeService
 */
class RecordOwnerMiddleware implements Middleware
{
    public const NOT_FOUND_MESSAGE = 'No record found with that ID.';

    protected OwnerScopeService $ownerScope;

    /** @var callable(Request): ?int */
    protected $ownerResolver;

    /**
     * @param OwnerScopeService $ownerScope
     * @param callable(Request): ?int $ownerResolver Returns the owning collaborator id of the requested record.
     */
    public function __construct(OwnerScopeService $ownerScope, callable $ownerResolver)
    {
        $this->ownerScope = $ownerScope;
        $this->ownerResolver = $ownerResolver;
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When there is no session.
     * @throws RestException 404 when an owner-bound session asks for a record that is missing or not its own.
     */
    public function process(Request $request): void
    {
        $user = $request->getUser();

        if (!$user) {
            throw new AuthorizationException('Authentication required.');
        }

        if ($this->ownerScope->isOrgWide($user)) {
            return;
        }

        try {
            $ownerId = ($this->ownerResolver)($request);
        } catch (RecordNotFoundException $e) {
            throw $this->notFound();
        } catch (DatastoreErrorException $e) {
            // Fail closed. The answer must not differ from a missing record.
            throw $this->notFound();
        }

        if (!$this->ownerScope->ownsRecordOf($user, $ownerId === null ? null : (int) $ownerId)) {
            throw $this->notFound();
        }
    }

    protected function notFound(): RestException
    {
        return new RestException(self::NOT_FOUND_MESSAGE, [], 404);
    }
}
