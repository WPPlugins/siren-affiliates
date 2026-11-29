<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * The page size rule for every list endpoint.
 *
 * `number` is the page size and `offset` is the first row.
 *
 *  - A missing `number` becomes the endpoint's default.
 *  - `number` below 1, or not a whole number, is refused with a 400. Zero used
 *    to mean "no limit" to the query layer and returned every row.
 *  - `number` above {@see MAX_PAGE_SIZE} is lowered to it. The response's
 *    `perPage` reports the size that was used.
 *  - `offset` below 0, or not a whole number, is refused with a 400.
 *
 * The values are written back as integers, so a controller can hand them to a
 * datastore as they are. {@see MAX_PAGE_SIZE} is the largest page the admin
 * UI asks for.
 *
 * A list controller that reads `number` must run this middleware.
 * tests/Core/Service/Middlewares/PageSizeRuleTest.php fails when one does not.
 */
class PageSizeMiddleware implements Middleware
{
    public const DEFAULT_PAGE_SIZE = 10;
    public const MAX_PAGE_SIZE = 200;

    public function __construct(
        private readonly int $defaultPageSize = self::DEFAULT_PAGE_SIZE,
        private readonly int $maxPageSize = self::MAX_PAGE_SIZE
    ) {
    }

    /**
     * @inheritDoc
     * @throws RestException When number or offset is out of range.
     */
    public function process(Request $request): void
    {
        $number = $this->defaultPageSize;

        if ($request->hasParam('number') && $request->getParam('number') !== null) {
            $number = $this->toWholeNumber($request->getParam('number'));

            if ($number === null || $number < 1) {
                throw new RestException(
                    \esc_html("number must be a whole number from 1 to {$this->maxPageSize}."),
                    ['param' => 'number', 'min' => 1, 'max' => $this->maxPageSize], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                    400
                );
            }
        }

        $offset = 0;

        if ($request->hasParam('offset') && $request->getParam('offset') !== null) {
            $offset = $this->toWholeNumber($request->getParam('offset'));

            if ($offset === null || $offset < 0) {
                throw new RestException(
                    'offset must be a whole number, 0 or greater.',
                    ['param' => 'offset', 'min' => 0],
                    400
                );
            }
        }

        $request->setParam('number', min($number, $this->maxPageSize));
        $request->setParam('offset', $offset);
    }

    private function toWholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d{1,9}$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
