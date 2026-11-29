<?php

namespace Siren\Jobs\Core\Models;

/**
 * One email, ready for the platform's mail transport.
 *
 * An {@see \Siren\Jobs\Core\Interfaces\EmailComposer} builds it when the
 * email job runs, so a retry hours after the email was queued carries
 * content, and links, as fresh as the first try's.
 *
 * An email that renders its own plain text carries it in {@see $text}. A
 * transport that can send it as the text part does ({@see \Siren\Core\Interfaces\SendsPlainText}),
 * and any other derives its own from the HTML.
 *
 * A job can wait days, so the address in its payload can go out of date. An
 * email whose composer reads the current one names it in {@see $recipient},
 * and the job sends there.
 */
final class ComposedEmail
{
    /**
     * @param list<string> $headers `Name: value` lines, the one shape every platform's mail transport reads.
     * @param string|null $text The email as plain text, when it renders its own.
     * @param string|null $recipient The address to send to, when the composer knows a newer one than the job's payload holds.
     */
    public function __construct(
        public readonly string $subject,
        public readonly string $body,
        public readonly array $headers = [],
        public readonly ?string $text = null,
        public readonly ?string $recipient = null
    ) {
    }
}
