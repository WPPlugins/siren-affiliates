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
use Siren\Jobs\Core\Events\EmailJobHeld;
use Siren\Jobs\Core\Events\EmailJobSent;
use Siren\Jobs\Core\Events\EmailJobSkipped;
use Siren\Jobs\Core\Exceptions\EmailHeldException;
use Siren\Jobs\Core\Exceptions\EmailNoLongerWantedException;
use Siren\Jobs\Core\Exceptions\RetryableJobException;
use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Interfaces\JobClock;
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
 * A composer that finds the email is not due yet throws
 * {@see EmailHeldException} with the time to look again. The job then sends
 * nothing and puts itself back in the queue until that time
 * ({@see JobService::holdUntil()}). A hold is no try and no skip. The first
 * hold marks `heldAt` in the job's progress map and raises
 * {@see EmailJobHeld}, so a long wait writes one note.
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
 *
 * RB2-9 (K3): once the send mark is saved, the job announces the send
 * ({@see EmailJobSent}) and writes `announcedAt` to its result, then runs
 * each step registered for its kind ({@see \Siren\Jobs\Core\Interfaces\SentEmailStep},
 * from {@see EmailComposerRegistryService::sentSteps()}) with the mark's
 * time, then writes `stepsDoneAt`. The send is announced once, before any
 * step, so the email's activity says it was sent whatever a step does. A
 * step that throws a {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException}
 * fails the try as a {@see RetryableJobException}, and the job is tried
 * again under {@see getRetryPolicy()}. Any other throw is rethrown as is,
 * which fails the job at once. Each step failure is logged at error with
 * `jobId`, `orgId`, `kind` and the step's class under `step`. A run of a job that sent
 * sends nothing: it announces the send only when `announcedAt` is missing,
 * runs the steps when `stepsDoneAt` is missing, and marks them done. A job
 * that sent before steps existed holds neither mark and ran its course
 * already, so a sent job with no step registered for its kind returns at
 * once as today.
 *
 * RB2-9 (M5): the executor's own saves of `announcedAt` and `stepsDoneAt`
 * fail the same way a step does. A {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException}
 * from either becomes a {@see RetryableJobException}, so a database blip
 * after the send retries the job and never strands the receipt. The
 * announce is at least once, not exactly once: a run that dies, or fails
 * to save `announcedAt`, after announcing announces again on its next run.
 * The activity can then hold two "sent" notes for one email, and never a
 * failed one.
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

    /**
     * The key under which a composer's data carries the day the job was
     * queued, for a composer that counts a latest time from it.
     */
    public const QUEUED_AT_KEY = 'jobQueuedAt';

    public function __construct(
        protected EmailStrategy $email,
        protected EmailComposerRegistryService $composers,
        protected JobService $jobs,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ?JobClock $clock = null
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
        if (isset($result['skippedAt'])) {
            return;
        }

        $payload = $job->getPayload();
        $kind = (string) ($payload['kind'] ?? '');

        if (isset($result['sentAt'])) {
            // A run that died after the send finishes what the send left.
            // A job with no step registered for its kind ran its course.
            if ($this->composers->sentSteps($kind) !== []) {
                $this->finishAfterSend($job, $context, $kind, new \DateTimeImmutable((string) $result['sentAt']));
            }

            return;
        }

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
            $email = $composer->compose($recipient, $data + [self::QUEUED_AT_KEY => $job->getCreatedDate()->format(DateTimeInterface::ATOM)]);
        } catch (EmailNoLongerWantedException $e) {
            $this->skip($job, $context, $e->reason);

            return;
        } catch (EmailHeldException $e) {
            $this->hold($job, $context, $e);

            return;
        } catch (RecordNotFoundException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html('The records the email needs could not be read: ' . $e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        // The composer may know a newer address than the one queued with the job.
        $to = $email->recipient ?? $recipient;
        $headers = $email->headers;
        $headers[] = self::IDEMPOTENCY_HEADER . ': ' . self::deliveryKey($job);

        try {
            if ($email->text !== null && $this->email instanceof SendsPlainText) {
                $this->email->sendWithText([$to], $email->subject, $email->body, $email->text, $headers);
            } else {
                $this->email->send([$to], $email->subject, $email->body, $headers);
            }
        } catch (EmailSendFailedException $e) {
            throw new RetryableJobException(\esc_html($e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        // Written straight away rather than at the end of the pass, so a
        // process that dies from here on leaves a job that knows it sent.
        $context->mergeResult(['sentAt' => $this->now()->format(DateTimeInterface::ATOM)]);
        $this->jobs->saveResult($job, $context->getResult());

        $this->finishAfterSend($job, $context, $kind, new \DateTimeImmutable((string) $context->getResult()['sentAt']));
    }

    /**
     * Announces the send when `announcedAt` is missing, runs the sent steps
     * of the job's kind when `stepsDoneAt` is missing, and marks each done.
     * A database failure from a step or from either mark's save fails the
     * try as retryable. Any other step failure is rethrown as it is.
     */
    protected function finishAfterSend(Job $job, JobContext $context, string $kind, \DateTimeImmutable $sentAt): void
    {
        $steps = $this->composers->sentSteps($kind);

        if ($steps === []) {
            // Nothing to finish, so no marks: the send is announced as it
            // always was, and a job of this kind that sent returns at once.
            $this->announce($job);

            return;
        }

        if (!isset($context->getResult()['announcedAt'])) {
            $this->announce($job);
            $context->mergeResult(['announcedAt' => $this->now()->format(DateTimeInterface::ATOM)]);
            $this->saveMark($job, $context, 'announcedAt');
        }

        if (isset($context->getResult()['stepsDoneAt'])) {
            return;
        }

        foreach ($steps as $step) {
            try {
                $step->afterSent($job, $sentAt);
            } catch (\Throwable $e) {
                $this->logger->error('An email was sent, but a step that finishes it failed: ' . $e->getMessage(), $this->logContext($job, $e) + [
                    'kind' => $kind,
                    'step' => $step::class,
                ]);

                if ($e instanceof DatastoreErrorException) {
                    throw new RetryableJobException(\esc_html('A step after the email went could not finish: ' . $e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                }

                throw $e;
            }
        }

        $context->mergeResult(['stepsDoneAt' => $this->now()->format(DateTimeInterface::ATOM)]);
        $this->saveMark($job, $context, 'stepsDoneAt');
    }

    /**
     * The job system's time, which a flow test moves, or the system's when
     * no clock is given. The send mark holds it, so a step that reads the
     * send time agrees with the time the rest of the job system goes by.
     */
    protected function now(): \DateTimeImmutable
    {
        return $this->clock === null ? new \DateTimeImmutable() : \DateTimeImmutable::createFromMutable($this->clock->now());
    }

    /**
     * The email went, so nothing a listener does may fail the job.
     */
    protected function announce(Job $job): void
    {
        try {
            $this->events->broadcast(new EmailJobSent($job));
        } catch (\Throwable $e) {
            $this->logger->error('An email was sent, but what listens for sent emails failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Saves the job's result after the send. A database failure fails the
     * try as retryable, since the email went and the retry finishes the job.
     */
    protected function saveMark(Job $job, JobContext $context, string $mark): void
    {
        try {
            $this->jobs->saveResult($job, $context->getResult());
        } catch (DatastoreErrorException $e) {
            throw new RetryableJobException(\esc_html("The email went, but the job's {$mark} mark could not be saved: " . $e->getMessage()), null, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * Puts a job whose email is not due yet back in the queue until the time
     * the composer names. A hold nothing can queue throws, and the task
     * handler fails the job with the reason. The first hold of a job marks it
     * in the progress map and announces it. A listener that fails is logged
     * and never undoes the hold.
     */
    protected function hold(Job $job, JobContext $context, EmailHeldException $held): void
    {
        $payload = $job->getPayload();
        $this->jobs->holdUntil($job, $held->until);

        // The handler leaves the job queued, with its payload as it was.
        $context->waitAs($payload);

        $progress = $job->getProgress();
        if (isset($progress['heldAt'])) {
            return;
        }

        $progress += [
            JobContext::KEY_TOTAL => $job->getTotalItems(),
            JobContext::KEY_PROCESSED => $job->getProcessedItems(),
            JobContext::KEY_FAILED => $job->getFailedItems(),
        ];
        $progress['heldAt'] = (new \DateTimeImmutable())->format(DateTimeInterface::ATOM);
        $context->updateProgress($progress);

        try {
            $this->events->broadcast(new EmailJobHeld($job, $held->reason, $held->until));
        } catch (\Throwable $e) {
            $this->logger->error('An email job was held, but what listens for held emails failed: ' . $e->getMessage(), $this->logContext($job, $e) + ['reason' => $held->reason]);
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
