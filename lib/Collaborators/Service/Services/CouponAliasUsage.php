<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Services\CouponAliasType;

/**
 * Marks a coupon code read or written through the older collaborator alias
 * routes. The answer carries a `Deprecation` header and a link to `/coupons`,
 * and the use is logged with the caller's plugin version, so Siren knows when
 * nothing calls them for coupons any more.
 */
class CouponAliasUsage
{
    /** The header a connected site's plugin sends with its version. */
    public const PLUGIN_VERSION_HEADER = 'X-Siren-Plugin-Version';

    public function __construct(protected LoggerStrategy $logger)
    {
    }

    /**
     * @param string $type The alias type the request named, or empty when it named none.
     */
    public function note(Request $request, Response $response, string $type, string $action): void
    {
        if ($type === '' || !CouponAliasType::isCoupon($type)) {
            return;
        }

        $response->setHeader('Deprecation', 'true');
        $response->setHeader('Link', '</coupons>; rel="successor-version"');

        $version = $request->getHeader(self::PLUGIN_VERSION_HEADER);

        $this->logger->info('A coupon code went through the older collaborator alias routes.', [
            'action' => $action,
            'type' => $type,
            'pluginVersion' => is_string($version) && $version !== '' ? $version : null,
        ]);
    }
}
