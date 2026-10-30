<?php

namespace Siren\Collaborators\Core\Models;

/**
 * The words a merchant wrote for an application email, ready to send: the
 * subject line, and the opening as HTML with every value escaped.
 *
 * @see \Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy
 */
final class ApplicationEmailText
{
    public function __construct(
        public readonly string $subject,
        public readonly string $messageHtml
    ) {
    }
}
