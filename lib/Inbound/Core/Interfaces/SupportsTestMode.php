<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Models\InboundTestPreview;

/**
 * An inbound source that can tell live deliveries from test deliveries.
 *
 * Platforms such as Stripe run a separate test mode and stamp every event
 * with the mode it came from. A source that reads that stamp lets the
 * receiver keep the two apart: a test event never reaches a live
 * connection's sales, and a live event never lands in a test connection's
 * log.
 *
 * {@see self::previewTestEvent()} is a dry run. It must not write anything,
 * raise any event, or touch any datastore. It only reads the payload.
 *
 * @see \Siren\Inbound\Service\Rest\ReceiveInboundWebhook
 * @see \Siren\Inbound\Service\Services\InboundTestModeService
 */
interface SupportsTestMode
{
    /**
     * Whether this source can run a test connection at all.
     *
     * @return bool
     */
    public function supportsTestMode(): bool;

    /**
     * Reads the mode the platform stamped on the delivery.
     *
     * @param Request $request The verified request.
     * @return bool|null True for live, false for test, null when the payload does not say.
     */
    public function isLiveMode(Request $request): ?bool;

    /**
     * Describes what the delivery would do on a live connection, without doing it.
     *
     * @param Request $request The verified request.
     * @return InboundTestPreview
     */
    public function previewTestEvent(Request $request): InboundTestPreview;
}
