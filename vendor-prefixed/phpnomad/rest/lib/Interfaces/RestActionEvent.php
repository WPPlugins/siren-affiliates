<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

interface RestActionEvent extends Event
{
    /**
     * @return Request
     */
    public function getRequest(): Request;

    /**
     * @return Response
     */
    public function getResponse(): Response;

    /**
     * @return ActionTypes::*
     */
    public function getAction(): string;
}