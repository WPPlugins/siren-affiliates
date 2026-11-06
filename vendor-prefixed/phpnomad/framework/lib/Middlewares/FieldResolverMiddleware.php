<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Middlewares;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class FieldResolverMiddleware implements Middleware
{
    protected CanGet $fieldResolverRegistry;

    public function __construct(CanGet $registry)
    {
        $this->fieldResolverRegistry = $registry;
    }

    public function process(Request $request): void
    {
        //TODO: IT WOULD BE NICE TO PROVIDE WARNINGS HERE WHEN THERE'S A FAILURE INSTEAD OF IGNORING INVALID FIELDS
        // IN CSV MIDDLEWARE.
        (new ConvertCsvMiddleware($this->fieldResolverRegistry->getKeys(), 'fields'))->process($request);
    }
}