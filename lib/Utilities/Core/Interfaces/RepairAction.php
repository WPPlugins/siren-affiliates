<?php

namespace Siren\Utilities\Core\Interfaces;

use Siren\Jobs\Core\Interfaces\JobContext;

/**
 * A named repair action invokable from the Status & Repair tab.
 *
 * Status contributors return rows with an optional `repairId`. When the user
 * clicks the repair button, the UI POSTs to /utilities/repairs/{id}; the
 * {@see \Siren\Utilities\Service\Executors\RepairJobExecutor} resolves the
 * action by ID and invokes {@see run()} inside the job framework.
 *
 * Actions should be idempotent where possible. Repeated runs on a healthy
 * install should be no-ops, not errors.
 *
 * Actions receive a {@see JobContext} so long-running repairs (purges,
 * compactions, backfills) can batch their work through
 * {@see JobContext::continueAs()} — each pass deletes a small slice,
 * reports progress via {@see JobContext::updateProgress()}, and
 * re-enqueues the same job with cursor state in `$args` if there is
 * more to do. Single-pass repairs ignore the context.
 */
interface RepairAction
{
    /**
     * Stable machine identifier (used in URLs and status-row `repairId`).
     *
     * Static so the registry can key each repair by its class without
     * instantiating it (the container resolves the instance only when a
     * user actually triggers that repair).
     */
    public static function getId(): string;

    /**
     * Short human-readable label shown on the button.
     */
    public function getLabel(): string;

    /**
     * One-sentence description shown in a confirmation dialog or tooltip.
     */
    public function getDescription(): string;

    /**
     * Optional inputs the repair accepts. Each entry: label, description,
     * type ('int' | 'string' | 'bool'), default. Empty array means no args.
     *
     * @return array<string, array{label: string, description: string, type: string, default: mixed}>
     */
    public function getArgs(): array;

    /**
     * Run the action. Throw on failure; return a human-readable result
     * message on success (e.g. "Purged 1,234 opportunities.").
     *
     * Batch-aware repairs use $context to report progress and to call
     * $context->continueAs($nextArgs) when more work remains — the
     * framework re-dispatches the same job so the next batch runs in a
     * fresh task-worker slot, inside the web-context time limit.
     *
     * @param array<string, mixed> $args
     */
    public function run(array $args, JobContext $context): string;
}
