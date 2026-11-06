<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Email\Interfaces;

use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;

interface EmailStrategy
{
    /**
     * @param array $to
     * @param string $subject
     * @param string $body
     * @param array $headers
     * @return mixed
     * @throws EmailSendFailedException
     */
    public function send(array $to, string $subject, string $body, array $headers): void;
}