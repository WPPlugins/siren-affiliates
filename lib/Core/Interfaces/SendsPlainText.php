<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;

/**
 * A mail transport that takes an HTML email's plain text as its sender wrote
 * it, instead of deriving its own from the HTML.
 *
 * Siren's notifications render their own plain text beside the HTML, with
 * the links and paragraph breaks a reader of the text needs
 * ({@see \Siren\Notifications\Core\Models\RenderedNotification}). A
 * transport that can carry both sends that text as the text part. Any other
 * transport takes the HTML alone through
 * {@see \PHPNomad\Email\Interfaces\EmailStrategy::send()}.
 */
interface SendsPlainText
{
    /**
     * @param array<int, string> $to
     * @param array<int|string, string> $headers The headers {@see \PHPNomad\Email\Interfaces\EmailStrategy::send()} takes.
     * @throws EmailSendFailedException
     */
    public function sendWithText(array $to, string $subject, string $html, string $text, array $headers): void;
}
