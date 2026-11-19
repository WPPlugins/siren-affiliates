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
use Siren\Jobs\Core\Events\EmailJobSkipped;
use Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException;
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
 * A composer that finds the email is no longer wanted, because the recipient
 * switched it off after it was queued, throws
 * {@see \Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException}. The job
 * then sends nothing, writes `skippedAt` and `skipReason` to its result,
 * raises {@see \Siren\Jobs\Core\Events\EmailJobSkipped}, and ends. It is
 * not a failure and is never tried again. A run of a job that already
 * skipped returns without composing. The sent mark is read first, so a job
 * that already sent is never composed again or marked skipped. Each skip
 * logs one info line with the job id and the reason, never the address, and
 * a listener that fails after the skip is logged as an error and does not
 * fail the job. A skip mark that cannot be saved is logged as an error too,
 * and the job still ends as skipped. It is not failed or tried again,
 * because the email was rightly not sent.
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
        $result = $job->getResult();

        // The sent mark is read first, so a job that sent is never composed
        // again or marked skipped. A job that skipped is never composed again.
        if (isset($result['sentAt']) || isset($result['skippedAt'])) {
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
        } catch (EmailNoLongerWantedException $e) {
            $this->skip($job, $context, $e->reason);

            return;
        } catch (RecordNotFoundException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html('The records the email needs could not be read: ' . $e->getMessage()), null, $e);
        }

        $headers = $email->headers;
        $headers[] = self::IDEMPOTENCY_HEADER . ': ' . self::deliveryKey($job);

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

    /**
     * Ends a job whose email is no longer wanted: writes `skippedAt` and
     * `skipReason` to its result straight away, logs the job and the reason
     * (never the address), and announces the skip. A listener that fails is
     * logged and does not fail the job, since nothing is left to retry.
     *
     * A skip mark that cannot be saved is logged and the job still ends as
     * skipped, since the email was rightly not sent. The mark stays in the
     * job's context, which the job's last write at the end of the pass
     * saves again.
     */
    protected function skip(Job $job, JobContext $context, string $reason): void
    {
        $context->mergeResult([
            'skippedAt' => (new \DateTimeImmutable())->format(DateTimeInterface::ATOM),
            'skipReason' => $reason,
        ]);

        try {
            $this->jobs->saveResult($job, $context->getResult());
        } catch (DatastoreErrorException $e) {
            $this->logger->error('An email job ended without sending, but its skip mark could not be saved. It still ends as skipped and is not tried again: ' . $e->getMessage(), $this->logContext($job, $e) + ['reason' => $reason]);
        }

        $this->logger->info('An email job ended without sending, because the email is no longer wanted.', [
            'jobId' => $job->getJobId(),
            'reason' => $reason,
        ]);

        try {
            $this->events->broadcast(new EmailJobSkipped($job, $reason));
        } catch (\Throwable $e) {
            $this->logger->error('An email job was skipped, but what listens for skipped emails failed: ' . $e->getMessage(), $this->logContext($job, $e) + ['reason' => $reason]);
        }
    }

    /**
     * The key the transport receives in {@see IDEMPOTENCY_HEADER}: a hash of
     * the job's key, since that key can hold the recipient's address. Logs
     * about an email job name it this way, so they match the transport's.
     */
    public static function deliveryKey(Job $job): string
    {
        return hash('sha256', self::TYPE . ':' . ($job->getIdempotencyKey() ?? $job->getJobId()));
    }

    /**
     * What an error about a job logs, so an operator can find it: its org,
     * its id, its delivery key as the transport logs it, and the
     * exception's class. Never the recipient's address.
     *
     * @return array<string, mixed>
     */
    protected function logContext(Job $job, \Throwable $e): array
    {
        return [
            'orgId' => $job->getOrgId(),
            'jobId' => $job->getJobId(),
            'idempotencyKey' => self::deliveryKey($job),
            'exceptionClass' => $e::class,
            'exception' => $e,
        ];
    }
}
