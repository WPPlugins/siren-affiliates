<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Fetch\Interfaces;

use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

interface FetchStrategy{

    /**
     * @param FetchPayload $payload
     * @return Response
     */
    public function fetch(FetchPayload $payload): Response;
}