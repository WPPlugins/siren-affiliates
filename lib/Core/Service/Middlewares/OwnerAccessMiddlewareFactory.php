<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Core\Interfaces\OwnedByCollaborator;
use Siren\Core\Service\Services\OwnerScopeService;

/**
 * The one place controllers get their record-ownership middleware from.
 *
 * Inject this and add one line to getMiddleware(), after the type-level
 * authorization middleware and after validation:
 *
 * ```php
 * $this->ownerAccess->forRecord($this->datastore),       // GET /obligations/{id}
 * $this->ownerAccess->forCollaborator('collaboratorId'), // a route keyed by collaborator id
 * $this->ownerAccess->orgWideOnly(),                     // bulk actions
 * ```
 *
 * List routes use {@see AutoFilterByOwnerMiddleware} instead, which forces
 * the session's own collaborator id into the query.
 *
 * @see RecordOwnerMiddleware
 * @see OwnerScopeService
 */
class OwnerAccessMiddlewareFactory
{
    protected OwnerScopeService $ownerScope;

    public function __construct(OwnerScopeService $ownerScope)
    {
        $this->ownerScope = $ownerScope;
    }

    /**
     * For a by-id route whose record belongs to one collaborator.
     *
     * @param DatastoreHasPrimaryKey $datastore Its find() must return a model that is {@see OwnedByCollaborator}.
     * @param string $idParam The route parameter holding the record id.
     */
    public function forRecord(DatastoreHasPrimaryKey $datastore, string $idParam = 'id'): RecordOwnerMiddleware
    {
        return new RecordOwnerMiddleware(
            $this->ownerScope,
            static function (Request $request) use ($datastore, $idParam): ?int {
                $id = $request->getParam($idParam);

                if (!is_numeric($id)) {
                    return null;
                }

                $record = $datastore->find((int) $id);

                // A model that cannot name its owner has no owner to match.
                return $record instanceof OwnedByCollaborator ? $record->getCollaboratorId() : null;
            }
        );
    }

    /**
     * For a route whose parameter IS the collaborator id (the profile, and
     * sub-resources keyed by collaborator).
     */
    public function forCollaborator(string $idParam = 'id'): RecordOwnerMiddleware
    {
        return new RecordOwnerMiddleware(
            $this->ownerScope,
            static function (Request $request) use ($idParam): ?int {
                $id = $request->getParam($idParam);

                return is_numeric($id) ? (int) $id : null;
            }
        );
    }

    /**
     * For routes an owner-bound session may never call.
     */
    public function orgWideOnly(): OrgWideAccessMiddleware
    {
        return new OrgWideAccessMiddleware($this->ownerScope);
    }

    /**
     * For update routes an owner may call on their own record with a limited
     * set of fields.
     *
     * @param string[] $editable
     * @param string[] $protected
     * @param string[] $routeParams
     */
    public function editableFields(array $editable, array $protected = [], array $routeParams = ['id']): OwnerEditableFieldsMiddleware
    {
        return new OwnerEditableFieldsMiddleware($this->ownerScope, $editable, $protected, $routeParams);
    }

    /**
     * The scope service itself, for controllers that filter a set of records
     * in their own loop (exports).
     */
    public function scope(): OwnerScopeService
    {
        return $this->ownerScope;
    }
}
