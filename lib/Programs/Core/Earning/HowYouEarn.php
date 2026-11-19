<?php

namespace Siren\Programs\Core\Earning;

/**
 * GET /portal/how-you-earn's answer for one collaborator in one org.
 *
 * - `paths`: each distinct {@see EarningPath} once. Paths that read the same
 *   (same action, reward, window and approval) collapse into one however many
 *   programs produce them, so the answer never counts programs. Ordered by
 *   action ({@see EarningAction::order()}), then by the reward's JSON, so the
 *   order says nothing about which program came first.
 * - `payout`: the org's automatic payout route per currency, ordered by
 *   currency. A currency with none is paid by the org directly.
 *
 * @see \Siren\SaaS\Collaborators\Portal\HowYouEarnReader
 */
final class HowYouEarn
{
    /** @var list<EarningPath> */
    public readonly array $paths;

    /** @var list<PayoutRoute> */
    public readonly array $payout;

    /**
     * @param iterable<EarningPath> $paths
     * @param iterable<PayoutRoute> $payout
     */
    public function __construct(iterable $paths, iterable $payout)
    {
        $unique = [];

        foreach ($paths as $path) {
            $unique[$path->key()] ??= $path;
        }

        $sorted = array_values($unique);
        usort($sorted, fn(EarningPath $a, EarningPath $b): int => [$a->action->order(), $a->key()] <=> [$b->action->order(), $b->key()]);

        $routes = [];
        foreach ($payout as $route) {
            $routes[$route->currency->code . '|' . $route->method->value] ??= $route;
        }
        ksort($routes);

        $this->paths = $sorted;
        $this->payout = array_values($routes);
    }

    /** @return array{paths: list<array<string, mixed>>, payout: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'paths' => array_map(fn(EarningPath $path): array => $path->toArray(), $this->paths),
            'payout' => array_map(fn(PayoutRoute $route): array => $route->toArray(), $this->payout),
        ];
    }
}
