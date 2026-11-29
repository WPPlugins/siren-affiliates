<?php

namespace Siren\WordPress\Core\Support;

use Throwable;

/**
 * A thrown exception's message as plain text.
 *
 * The WordPress zips escape every thrown message with esc_html() where it is
 * thrown, because WordPress.org reviews a throw as output (see
 * bin/build-lib/exception-message-escaper.php). Code that puts a message
 * into data, such as a JSON response or a status row the admin app shows as
 * text, reads it through here so the text reads as it was written. Code that
 * prints a message into HTML escapes it there, with esc_html(), which leaves
 * the build's entities as they are.
 */
final class ThrownMessage
{
    public static function text(Throwable $e): string
    {
        return self::decode($e->getMessage());
    }

    /**
     * A message the build may have escaped, as plain text. Text with no
     * entities comes back as it was.
     */
    public static function decode(string $message): string
    {
        return html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
