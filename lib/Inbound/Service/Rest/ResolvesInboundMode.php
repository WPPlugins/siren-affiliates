<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Interfaces\SupportsTestMode;

/**
 * Reads the `mode` parameter the connection endpoints accept.
 *
 * A missing mode means live, which is what every caller sent before test
 * mode existed. Test mode is refused for a source that cannot tell test
 * deliveries from live ones.
 */
trait ResolvesInboundMode
{
    /**
     * Whether the source can run a test connection.
     *
     * @param InboundSourceStrategy $strategy
     * @return bool
     */
    protected function sourceSupportsTestMode(InboundSourceStrategy $strategy): bool
    {
        return $strategy instanceof SupportsTestMode && $strategy->supportsTestMode();
    }

    /**
     * Resolves the requested mode for a source.
     *
     * @param Request $request
     * @param InboundSourceStrategy $strategy
     * @return string One of the InboundMode constants.
     * @throws RestException When the mode is unknown (400) or the source has no test mode (400).
     */
    protected function resolveMode(Request $request, InboundSourceStrategy $strategy): string
    {
        $mode = $request->getParam('mode');

        if ($mode === null || $mode === '') {
            return InboundMode::LIVE;
        }

        if (!InboundMode::isValid($mode)) {
            throw new RestException('Mode must be "live" or "test".', [], 400);
        }

        if ($mode === InboundMode::TEST && !$this->sourceSupportsTestMode($strategy)) {
            throw new RestException('Test mode is not available for this source.', [], 400);
        }

        return $mode;
    }
}
