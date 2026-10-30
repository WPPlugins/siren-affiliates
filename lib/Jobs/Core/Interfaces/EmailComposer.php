<?php

namespace Siren\Jobs\Core\Interfaces;

use Siren\Jobs\Core\Models\ComposedEmail;

/**
 * Builds one kind of email when its job runs.
 *
 * A feature that queues an email ({@see \Siren\Jobs\Service\Services\EmailJobQueue})
 * stores only the ids and settings the email needs. The composer reads the
 * records again and renders the message at send time, so nothing rendered,
 * and no signed link, sits in the jobs table, and a link that expires is
 * signed for the try that sends it.
 *
 * Composers are registered by kind through
 * {@see \Siren\Jobs\Core\Events\EmailComposerRegistryInitiated}.
 */
interface EmailComposer
{
    /**
     * The stable name the job's payload stores to find this composer again.
     */
    public static function getKind(): string;

    /**
     * Builds the email for one recipient.
     *
     * Any throw is a failure a later try can't clear, such as a record that
     * was deleted or a template that is missing, and fails the job at once.
     *
     * @param array<string, mixed> $data What the feature stored when it queued the email.
     */
    public function compose(string $recipient, array $data): ComposedEmail;
}
