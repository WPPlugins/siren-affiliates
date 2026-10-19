<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Fills in the `fields` parameter of a list request that did not send one.
 *
 * A list endpoint that resolves fields through a registry has nothing to
 * return without the parameter, and used to refuse the request with a 400.
 * A plain `GET /collaborators` is the first call an API customer makes, so
 * each endpoint now names a default set and this middleware applies it.
 *
 * Add it before the ValidationMiddleware and the FieldResolverMiddleware. It
 * writes the default as the same comma-separated string a caller would send,
 * so both treat it exactly like a caller's value. The field resolver drops any
 * default the current tier has no resolver for.
 *
 * ```php
 * return [
 *     $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
 *     new DefaultFieldsMiddleware(self::DEFAULT_FIELDS),
 *     new ValidationMiddleware($this),
 *     new FieldResolverMiddleware($this->fieldResolverRegistry),
 * ];
 * ```
 */
class DefaultFieldsMiddleware implements Middleware
{
    /** @var string[] */
    protected array $defaultFields;

    protected string $fieldsParam;

    /**
     * @param string[] $defaultFields Field names returned when the request names none.
     * @param string $fieldsParam The query parameter that carries the field list.
     */
    public function __construct(array $defaultFields, string $fieldsParam = 'fields')
    {
        $this->defaultFields = $defaultFields;
        $this->fieldsParam = $fieldsParam;
    }

    public function process(Request $request): void
    {
        $fields = $request->getParam($this->fieldsParam);

        if ($fields === null || $fields === '' || $fields === []) {
            $request->setParam($this->fieldsParam, implode(',', $this->defaultFields));
        }
    }
}
