<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Products\Core\Support\ProductTypeNames;

/**
 * Marks a `/mappings` call about product owners as the older way in.
 *
 * Product owners live on Siren's products now. The owner mappings stay in
 * step with them, so older panels, API keys and the migration channel keep
 * working, but each such call answers with a `Deprecation` header and a link
 * to the product routes, and is logged, so Siren can tell when nobody uses
 * them any more and they can go.
 */
class ProductMappingUse
{
    /** The route that replaces product owner mappings. */
    public const SUCCESSOR = '/products';

    public function __construct(protected LoggerStrategy $logger)
    {
    }

    /**
     * Notes the call when it named a product owner type.
     */
    public function note(Request $request, Response $response, string $route): void
    {
        $type = trim((string) ($request->getParam('externalType') ?? ''));

        if ($type === '' || ProductTypeNames::ofOwnerType($type) === null) {
            return;
        }

        $response->setHeader('Deprecation', 'true');
        $response->setHeader('Link', '<' . self::SUCCESSOR . '>; rel="successor-version"');

        $this->logger->info('A caller used product owner mappings, which the product routes replace.', [
            'route' => $route,
            'type' => mb_substr($type, 0, 100),
            'userAgent' => mb_substr((string) ($request->getHeader('User-Agent') ?? ''), 0, 200),
        ]);
    }

    /**
     * The same notice, for a route that writes its response before its
     * interceptors run, such as a list.
     */
    public function interceptorFor(string $route): Interceptor
    {
        return new class ($this, $route) implements Interceptor {
            public function __construct(private ProductMappingUse $use, private string $route)
            {
            }

            public function process(Request $request, Response $response): void
            {
                $this->use->note($request, $response, $this->route);
            }
        };
    }
}
