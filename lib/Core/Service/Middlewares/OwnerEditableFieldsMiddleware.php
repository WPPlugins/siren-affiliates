<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Service\Services\OwnerScopeService;

/**
 * Limits what an owner-bound session may change on its own record.
 *
 * Owning a record is not the same as being allowed to set every field on it.
 * A collaborator may fix their name. They may not approve themselves, join a
 * program, or move into a group, because those decide what they get paid.
 *
 * Org-wide sessions pass untouched. For an owner-bound session:
 *  - a protected field in the request is refused with 403, so the caller
 *    learns the change did not happen,
 *  - every other field that is not on the editable list is removed from the
 *    request before validation, the controller, and the action listeners see
 *    it. A field added to the route later is therefore closed to owners until
 *    someone puts it on the editable list.
 *
 * @see OwnerAccessMiddlewareFactory::editableFields()
 */
class OwnerEditableFieldsMiddleware implements Middleware
{
    protected OwnerScopeService $ownerScope;

    /** @var string[] */
    protected array $editable;

    /** @var string[] */
    protected array $protected;

    /** @var string[] */
    protected array $routeParams;

    /**
     * @param OwnerScopeService $ownerScope
     * @param string[] $editable Fields an owner may send.
     * @param string[] $protected Fields that are refused with 403 when an owner sends them.
     * @param string[] $routeParams Route parameters, which are never stripped.
     */
    public function __construct(
        OwnerScopeService $ownerScope,
        array $editable,
        array $protected = [],
        array $routeParams = ['id']
    ) {
        $this->ownerScope = $ownerScope;
        $this->editable = $editable;
        $this->protected = $protected;
        $this->routeParams = $routeParams;
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When there is no session, or an owner-bound session sends a protected field.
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

        $sent = array_map('strval', array_keys($request->getParams()));

        $refused = array_values(array_intersect($this->protected, $sent));
        if ($refused !== []) {
            throw new AuthorizationException(
                \esc_html('You cannot change these fields on your own record: ' . implode(', ', $refused) . '.'
            ));
        }

        $keep = array_merge($this->editable, $this->routeParams);
        foreach ($sent as $name) {
            if (!in_array($name, $keep, true)) {
                $request->removeParam($name);
            }
        }
    }
}
