<?php

namespace Siren\Jobs\Service\Executors;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Email\Exceptions\EmailSendFailedException;
use Siren\Vendor\PHPNomad\Email\Interfaces\EmailStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\SendsPlainText;
use Siren\Jobs\Core\Events\EmailJobSent;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Interfaces\RetriesFailedJobs;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Core\Models\JobRetryPolicy;
use Siren\Jobs\Service\Services\EmailComposerRegistryService;
use Siren\Jobs\Service\Services\JobService;
use Siren\Utilities\Core\Models\UtilitiesAccess;

/**
 * Sends one email to one recipient through the platform's mail transport.
 *
 * Any feature can queue an email instead of sending it inline
 * ({@see \Siren\Jobs\Service\Services\EmailJobQueue}), so a mail transport
 * that is down for a while delays the email rather than losing it. The
 * payload names the kind of email, the recipient and the ids the email
 * needs. The kind's {@see EmailComposer} renders the message when the job
 * runs.
 *
 * A send the transport refuses is tried again under {@see getRetryPolicy()},
 * ten tries over about six hours, and so is a database that could not be
 * read while the email was rendered, or a composer that throws
 * {@see RetryableJobException} itself. A failure a later try can't clear
 * fails the job at once: no recipient, no composer for the kind, a record
 * that was deleted, or anything else the composer throws, such as a missing
 * template.
 *
 * Idempotent in two places. The send is written to the job's result as soon
 * as the transport takes it, and a run of a job that already sent returns
 * without sending again. And every send carries the job's key in the
 * {@see IDEMPOTENCY_HEADER}, so a transport that dedupes, such as Siren
 * Cloud's, delivers once even when a try sent but never heard back.
 */
class SendEmailJobExecutor implements JobExecutor, RetriesFailedJobs
{
    public const TYPE = 'send_email';

    /**
     * Carries the job's key to the mail transport. Siren Cloud's transport
     * reads it as the delivery's idempotency key. On WordPress it travels
     * as an ordinary extra header, holding only a hash.
     *
     * @see \Siren\SaaS\Strategies\EngineEmailStrategy::IDEMPOTENCY_HEADER
     */
    public const IDEMPOTENCY_HEADER = 'X-Siren-Idempotency-Key';

    public function __construct(
        protected EmailStrategy $email,
        protected EmailComposerRegistryService $composers,
        protected JobService $jobs,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    /**
     * Only those who can see Siren's tools may follow an email job.
     */
    public static function getAccessClass(): string
    {
        return UtilitiesAccess::class;
    }

    public function getRetryPolicy(): JobRetryPolicy
    {
        return new JobRetryPolicy(10, 60, 3600);
    }

    public function execute(Job $job, JobContext $context): void
    {
        if (isset($job->getResult()['sentAt'])) {
            return;
        }

        $payload = $job->getPayload();
        $kind = (string) ($payload['kind'] ?? '');
        $recipient = trim((string) ($payload['recipient'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($recipient === '') {
            throw new \InvalidArgumentException('The email job names no recipient.');
        }

        $composer = $this->composers->find($kind);

        if ($composer === null) {
            throw new \RuntimeException(\esc_html(sprintf('No email composer is registered for "%s".', $kind)));
        }

        try {
            $email = $composer->compose($recipient, $data);
        } catch (RecordNotFoundException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html('The records the email needs could not be read: ' . $e->getMessage()), null, $e);
        }

        $headers = $email->headers;
        $headers[] = self::IDEMPOTENCY_HEADER . ': ' . hash('sha256', self::TYPE . ':' . ($job->getIdempotencyKey() ?? $job->getJobId()));

        try {
            if ($email->text !== null && $this->email instanceof SendsPlainText) {
                $this->email->sendWithText([$recipient], $email->subject, $email->body, $email->text, $headers);
            } else {
                $this->email->send([$recipient], $email->subject, $email->body, $headers);
            }
        } catch (EmailSendFailedException $e) {
            throw new RetryableJobException(\esc_html($e->getMessage()), null, $e);
        }

        // Written straight away rather than at the end of the pass, so a
        // process that dies from here on leaves a job that knows it sent.
        $context->mergeResult(['sentAt' => (new \DateTimeImmutable())->format(DateTimeInterface::ATOM)]);
        $this->jobs->saveResult($job, $context->getResult());

        // The email went, so nothing a listener does may fail the job.
        try {
            $this->events->broadcast(new EmailJobSent($job));
        } catch (\Throwable $e) {
            $this->logger->error('An email was sent, but what listens for sent emails failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
