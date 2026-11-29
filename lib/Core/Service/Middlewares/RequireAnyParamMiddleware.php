<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Refuses a request that sends none of the named params, or sends each of
 * them empty, with a 400.
 *
 * For a list that must stay narrow, such as mappings, where a query with no
 * type would list every mapping of an organization.
 */
class RequireAnyParamMiddleware implements Middleware
{
    /**
     * @param string[] $params At least one of these must hold a value.
     */
    public function __construct(protected array $params)
    {
    }

    /**
     * @inheritDoc
     * @throws RestException When none of the params holds a value.
     */
    public function process(Request $request): void
    {
        foreach ($this->params as $param) {
            $value = $request->getParam($param);

            if ((is_string($value) && trim($value) !== '') || is_int($value)) {
                return;
            }
        }

        throw new RestException(
            \esc_html('Send at least one of: ' . implode(', ', $this->params) . '.'),
            ['params' => $this->params], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            400
        );
    }
}
