<?php

namespace Siren\Collaborators\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Inbound\Core\Models\SiteCheck;

/**
 * Middleware that resolves collaborator alias references to numeric IDs.
 *
 * Accepts values in the format `{alias-type}:{alias-code}` and resolves them
 * to the corresponding collaborator ID. This allows API consumers to reference
 * collaborators by their tracking codes, coupon codes, etc. instead of numeric IDs.
 *
 * Examples:
 * - `tracking:REF123` → resolves to collaborator ID via tracking alias
 * - `coupon:SAVE20` → resolves to collaborator ID via coupon alias
 * - `42` → passes through unchanged (already numeric)
 *
 * If the alias cannot be resolved, the original value is left unchanged
 * and validation will fail with an invalid ID error.
 *
 * A `coupon:` reference reads Siren's coupon records where a route passes
 * {@see CouponCodeHolder}: it resolves only when every coupon with that code
 * the caller can reach credits the same collaborator.
 */
class CollaboratorAliasResolverMiddleware implements Middleware
{
    protected const ALIAS_PATTERN = '/^([a-zA-Z_]+):(.+)$/';

    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected string $paramName;
    protected ?CouponCodeHolder $couponHolders;

    /**
     * @param CollaboratorAliasesDatastore $aliasDatastore Datastore for alias lookups.
     * @param string $paramName The request parameter name to check (default: "collaboratorId").
     * @param CouponCodeHolder|null $couponHolders Who a coupon code credits. Without it, coupon codes resolve through aliases.
     */
    public function __construct(
        CollaboratorAliasesDatastore $aliasDatastore,
        string $paramName = 'collaboratorId',
        ?CouponCodeHolder $couponHolders = null
    ) {
        $this->aliasDatastore = $aliasDatastore;
        $this->paramName = $paramName;
        $this->couponHolders = $couponHolders;
    }

    /**
     * Processes the request, resolving alias references to collaborator IDs.
     *
     * @param Request $request The HTTP request.
     * @return void
     */
    public function process(Request $request): void
    {
        $value = $request->getParam($this->paramName);

        if ($value === null) {
            return;
        }

        // If already numeric, nothing to resolve
        if (is_numeric($value)) {
            return;
        }

        // Must be a string to parse as alias
        if (!is_string($value)) {
            return;
        }

        $resolved = $this->resolveAlias($value);

        if ($resolved !== null) {
            $request->setParam($this->paramName, $resolved);
        }
    }

    /**
     * Attempts to resolve an alias string to a collaborator ID.
     *
     * @param string $value The value to parse (e.g., "tracking:REF123").
     * @return int|null The collaborator ID, or null if not resolvable.
     */
    protected function resolveAlias(string $value): ?int
    {
        if (!preg_match(self::ALIAS_PATTERN, $value, $matches)) {
            return null;
        }

        $type = $matches[1];
        $code = $matches[2];

        // A one-time check code proves a site runs Siren's code. It is
        // reserved, so it never resolves to a collaborator, even one whose
        // own code happens to share the prefix. The visit factory records it.
        if ($type === 'tracking' && SiteCheck::isCheckCode($code)) {
            return null;
        }

        if ($type === 'coupon' && $this->couponHolders !== null) {
            return $this->couponHolders->soleHolderOf($code);
        }

        try {
            $alias = $this->aliasDatastore->getAliasByCode($code, $type);
            return $alias->getCollaboratorId();
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }
    }
}
