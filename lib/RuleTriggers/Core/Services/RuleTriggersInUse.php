<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Services\CacheableService;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumerStorageService;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Traits\LogsThrowablesAtLevel;

/**
 * The trigger ids each consumer's rules use in the current org.
 *
 * - It asks every registered consumer for its trigger ids and caches them
 *   per org, as a map from consumer id to ids, through the bound
 *   {@see CacheableService}, with the org from {@see RuleTriggerOrgScope}.
 *   The entry lives as long as the bound cache policy says: one hour in
 *   Cloud, the site's default on WordPress.
 * - Each org has a generation token, cached under the context
 *   `['type' => 'ruleTriggerGeneration', 'orgId' => <org>]`. The map is
 *   cached under `['type' => 'ruleTriggersInUse', 'orgId' => <org>,
 *   'generation' => <token>]`, with the token read before the consumers are
 *   asked. A fill that read the old token before a concurrent `forget()`
 *   writes its stale map under the old token, which nothing reads again.
 * - The cached value is `['registry' => <fingerprint>, 'map' => <map>]`. The
 *   fingerprint is the sha1 of the sorted consumer ids and the sorted rule
 *   trigger ids registered now. The org's token survives a deploy, so
 *   without it a deploy that adds a consumer or a trigger would read the old
 *   map until it expired. With it, a changed registry misses the old map,
 *   asks the consumers again and overwrites the entry.
 * - A token is a fresh random string every time one is written, so no token
 *   value comes back. When the token is missing (never written, expired or
 *   evicted), the fill writes a fresh one before it asks the consumers.
 * - {@see forget()} writes a fresh token through
 *   {@see UnitOfWork::afterCommit()}, so it lands once the rule save around
 *   it commits, and never when that save is undone. Outside a unit it lands
 *   at once. It reads the org when it's called and carries that org into the
 *   deferred write, so a later change of org can't retire the wrong set. The
 *   deferred work catches and logs its own failure, so nothing it throws
 *   reaches the commit.
 * - Siren Cloud's cache swallows a write it can't make and logs no error, and
 *   a read of a key that never landed answers as a miss
 *   (`CachedItemNotFoundException`). So {@see forget()} reads the token back
 *   after it writes it. When the read doesn't return the token just written,
 *   it writes a fresh one once more and reads it back again. When that fails
 *   too and a token was readable before the first write, it logs at error
 *   with `orgId`, `operation => forget` and `mayMissSends => true`, since the
 *   old set then stays until it expires. It doesn't read the token a third
 *   time, because a cache that latches after its failed write (Cloud's Redis
 *   strategy does) answers every later read as a miss. A cache that gave no
 *   token before the write holds no set to retire, so a process with no Redis
 *   logs nothing. A read of the token before the write that throws is logged
 *   as a warning with `orgId` and `operation => peek`.
 * - The cache is shared by every process of an application (Redis in
 *   Cloud). The class keeps no in-process memo, so every call reads the
 *   cache, and a `forget()` in a web request reaches the worker.
 * - A cache read, write or token write that throws is logged at error
 *   (`LoggerLevel::Error`) with `orgId`, `operation` (`read`, `write` or
 *   `forget`) and the exception, and never reaches the caller. A failed read
 *   is treated as a miss and the consumers are asked, and a map whose token
 *   read failed is not cached. A failed `forget()` leaves the old set in
 *   place until it expires, so its log says the org's new rules may not send
 *   until then, and carries `mayMissSends => true` in its context.
 * - A consumer whose read throws is logged at error with `consumerId`, `orgId`
 *   and the exception, and counts as using every trigger for that call. A
 *   map holding that answer is not cached.
 * - A registered consumer the cached map doesn't hold is logged as a warning
 *   with `consumerId` and `orgId`, and counts as using every trigger, as a
 *   failed read does. A consumer that isn't registered uses nothing.
 */
class RuleTriggersInUse
{
    use LogsThrowablesAtLevel;

    public function __construct(
        protected RuleTriggerConsumerStorageService $consumers,
        protected CacheableService $cache,
        protected RuleTriggerOrgScope $org,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger,
        protected ?RuleTriggerStorageService $triggers = null
    ) {
    }

    /** Whether some consumer uses the trigger id in the current org. */
    public function uses(string $triggerId): bool
    {
        foreach ($this->map() as $ids) {
            if ($ids === true || in_array($triggerId, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether one consumer uses the trigger id in the current org.
     */
    public function consumerUses(string $consumerId, string $triggerId): bool
    {
        $map = $this->map();

        if (!array_key_exists($consumerId, $map)) {
            // A map is built from the registered consumers, so one that holds none of them is damaged or from another release. A consumer that isn't registered has nothing to use.
            if (!$this->isRegistered($consumerId)) {
                return false;
            }

            $this->logger->warning(
                'The cached set of rule trigger ids in use does not hold a registered consumer, so it counts as using every trigger.',
                ['consumerId' => $consumerId, 'orgId' => $this->org->currentOrgId()]
            );

            return true;
        }

        $ids = $map[$consumerId];

        return $ids === true || in_array($triggerId, $ids, true);
    }

    /** Retires the current org's cached set, once the unit of work around it commits. */
    public function forget(): void
    {
        $this->forgetOrg($this->org->currentOrgId());
    }

    /**
     * Retires the named org's cached set, as {@see forget()} does for the
     * current org. For work that changes rules across orgs, such as an update
     * that rewrites every org's rows.
     */
    public function forgetOrg(int $orgId): void
    {
        $this->unitOfWork->afterCommit(function () use ($orgId): void {
            $failure = null;
            $before = $this->peekToken($orgId);

            // Cloud's cache swallows a write it can't make, so a write that didn't throw proves nothing. The token is read back, and written once more when it isn't there.
            foreach ([1, 2] as $attempt) {
                try {
                    if ($this->writeAndConfirmToken($orgId)) {
                        return;
                    }
                } catch (\Throwable $e) {
                    $failure = $e;
                }
            }

            $message = 'The cached set of rule trigger ids in use could not be retired, so the org\'s new rules may not send until the old set expires.';
            $context = ['orgId' => $orgId, 'operation' => 'forget', 'mayMissSends' => true];

            if ($failure !== null) {
                $this->logThrowable($failure, $message, $context);

                return;
            }

            // A cache that held nothing for the org (no Redis, or all of it down) has no set to retire, and the maps it can't keep are filled fresh each time. A token that was readable before the write means a set may outlive the retire. The token is not read again to compare, since a cache that latches after its failed write answers every later read as a miss, and the old set stays in Redis all the same.
            if ($before !== null) {
                $this->logger->error($message, $context);
            }
        });
    }

    /** The org's generation token as the cache gives it now, or null when it gives none. */
    protected function peekToken(int $orgId): ?string
    {
        $context = $this->generationContext($orgId);

        try {
            if ($this->cache->exists($context)) {
                $token = $this->cache->get($context);

                return is_string($token) && $token !== '' ? $token : null;
            }
        } catch (CachedItemNotFoundException) {
            // Gone since exists() answered, so it's a miss.
        } catch (\Throwable $e) {
            // A cache that can't answer holds nothing we can retire or confirm, and the forget that asked goes on without a token to compare.
            $this->logThrowable($e, 'The generation token of the rule trigger ids in use could not be read before it was retired.', ['orgId' => $orgId, 'operation' => 'peek'], LoggerLevel::Warning);
        }

        return null;
    }

    /**
     * Writes a fresh token and reads it back.
     *
     * @return bool Whether the read returned the token just written.
     */
    protected function writeAndConfirmToken(int $orgId): bool
    {
        $context = $this->generationContext($orgId);
        $token = $this->newToken();
        $this->cache->set($context, $token);

        try {
            return $this->cache->exists($context) && $this->cache->get($context) === $token;
        } catch (CachedItemNotFoundException) {
            // The write didn't land, which is the answer.
            return false;
        }
    }
    /**
     * Each consumer's ids, or `true` for a consumer whose read failed and so
     * counts as using every trigger.
     *
     * @return array<string, list<string>|true>
     */
    protected function map(): array
    {
        $orgId = $this->org->currentOrgId();
        $token = $this->readGeneration($orgId);

        if ($token !== null) {
            $cached = $this->readMap($orgId, $token);

            if ($cached !== null) {
                return $cached;
            }
        }

        $map = [];
        $complete = true;
        foreach ($this->consumers->getAll() as $consumer) {
            try {
                $map[$consumer::getId()] = $consumer->triggerIdsInUse();
            } catch (\Throwable $e) {
                $complete = false;
                $map[$consumer::getId()] = true;
                $this->logThrowable(
                    $e,
                    'A rule trigger consumer could not say which triggers it uses, so it counts as using every trigger.',
                    ['consumerId' => $consumer::getId(), 'orgId' => $orgId]
                );
            }
        }

        if ($token !== null && $complete) {
            $this->writeMap($orgId, $token, $map);
        }

        return $map;
    }

    /**
     * The org's generation token, written fresh when none is held. Null when
     * the cache couldn't give or take one, so the map isn't cached.
     */
    protected function readGeneration(int $orgId): ?string
    {
        $context = $this->generationContext($orgId);

        try {
            if ($this->cache->exists($context)) {
                $token = $this->cache->get($context);

                if (is_string($token) && $token !== '') {
                    return $token;
                }
            }
        } catch (CachedItemNotFoundException) {
            // Gone since exists() answered. Written fresh below, as for a missing one.
        } catch (\Throwable $e) {
            $this->logThrowable($e, 'The generation token of the rule trigger ids in use could not be read.', ['orgId' => $orgId, 'operation' => 'read']);
            $this->writeGeneration($orgId);

            return null;
        }

        return $this->writeGeneration($orgId);
    }

    protected function writeGeneration(int $orgId): ?string
    {
        $token = $this->newToken();

        try {
            $this->cache->set($this->generationContext($orgId), $token);
        } catch (\Throwable $e) {
            $this->logThrowable($e, 'The generation token of the rule trigger ids in use could not be written.', ['orgId' => $orgId, 'operation' => 'write']);

            return null;
        }

        return $token;
    }

    /** @return array<string, list<string>>|null Null on a miss or a failed read. */
    protected function readMap(int $orgId, string $token): ?array
    {
        $context = $this->mapContext($orgId, $token);

        try {
            if ($this->cache->exists($context)) {
                $entry = $this->cache->get($context);

                // An entry written for another registry, or in another shape, is a miss, and the fill that follows overwrites it.
                if (is_array($entry) && ($entry['registry'] ?? null) === $this->registryFingerprint() && is_array($entry['map'] ?? null)) {
                    return $entry['map'];
                }

                return null;
            }
        } catch (CachedItemNotFoundException) {
            // Gone since exists() answered, so it's a miss.
        } catch (\Throwable $e) {
            $this->logThrowable($e, 'The cached set of rule trigger ids in use could not be read, so the consumers are asked.', ['orgId' => $orgId, 'operation' => 'read']);
        }

        return null;
    }

    /** @param array<string, list<string>|true> $map Holds no `true` when it is written, since a failed read stops the write. */
    protected function writeMap(int $orgId, string $token, array $map): void
    {
        try {
            $this->cache->set($this->mapContext($orgId, $token), ['registry' => $this->registryFingerprint(), 'map' => $map]);
        } catch (\Throwable $e) {
            $this->logThrowable($e, 'The set of rule trigger ids in use could not be cached, so the consumers are asked again next time.', ['orgId' => $orgId, 'operation' => 'write']);
        }
    }

    /** @return array<string, mixed> */
    protected function generationContext(int $orgId): array
    {
        return ['type' => 'ruleTriggerGeneration', 'orgId' => $orgId];
    }

    /** @return array<string, mixed> */
    protected function mapContext(int $orgId, string $token): array
    {
        return ['type' => 'ruleTriggersInUse', 'orgId' => $orgId, 'generation' => $token];
    }

    /**
     * The sha1 of the sorted consumer ids and the sorted rule trigger ids
     * registered now. A map cached with another fingerprint isn't read, so a
     * deploy that adds or removes a consumer or a trigger never reads the old
     * map. With no trigger registry given, the trigger ids are left out.
     */
    protected function registryFingerprint(): string
    {
        $consumers = [];
        foreach ($this->consumers->getAll() as $consumer) {
            $consumers[] = $consumer::getId();
        }
        sort($consumers);

        $triggers = [];
        foreach ($this->triggers?->getAll() ?? [] as $trigger) {
            $triggers[] = $trigger::getId();
        }
        sort($triggers);

        return sha1((string) json_encode([$consumers, $triggers]));
    }

    protected function isRegistered(string $consumerId): bool
    {
        foreach ($this->consumers->getAll() as $consumer) {
            if ($consumer::getId() === $consumerId) {
                return true;
            }
        }

        return false;
    }

    /** A fresh random string, so no token value ever comes back. */
    protected function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
