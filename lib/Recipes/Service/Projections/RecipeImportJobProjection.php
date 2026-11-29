<?php

namespace Siren\Recipes\Service\Projections;

use Siren\Jobs\Core\Models\Job;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;

/**
 * One-way projector: generic {@see Job} of type 'recipe_import' →
 * the pre-refactor RecipeImportJob response shape that the frontend
 * import tab consumes today.
 *
 * Centralising the projection keeps ApplyRecipe's 202 body,
 * GetRecipeImport's detail poll, and ListRecipeImports' list rows
 * in lockstep. When the frontend collapses onto a generic job
 * detail screen, this projector and its callers go away together.
 */
final class RecipeImportJobProjection
{
    /**
     * Full projection for single-job endpoints (POST /recipes/apply,
     * GET /recipes/imports/{jobId}).
     *
     * @return array<string, mixed>
     */
    public function toDetail(Job $job): array
    {
        $progress = $job->getProgress();
        $result = $job->getResult();
        return [
            'jobId' => $job->getJobId(),
            'status' => $job->getStatus(),
            'totalItems' => $job->getTotalItems(),
            'processedItems' => $job->getProcessedItems(),
            'failedItems' => $job->getFailedItems(),
            'perStanzaTotals' => is_array($progress['perStanzaTotals'] ?? null) ? $progress['perStanzaTotals'] : [],
            'perStanzaProcessed' => is_array($progress['perStanzaProcessed'] ?? null) ? $progress['perStanzaProcessed'] : [],
            'created' => is_array($result['createdEntities'] ?? null) ? $result['createdEntities'] : [],
            'collaboratorResults' => $this->collaboratorResults($result),
            'collaboratorSummary' => $this->collaboratorSummary($this->collaboratorResults($result)),
            'productResults' => $this->resultsOf($result, 'productResults'),
            'productSummary' => $this->outcomeCounts($this->resultsOf($result, 'productResults')),
            'programResults' => $this->resultsOf($result, 'programResults'),
            'conditionSetResults' => $this->resultsOf($result, 'conditionSetResults'),
            'conditionSetSummary' => $this->outcomeCounts($this->resultsOf($result, 'conditionSetResults'), ['added', 'kept', 'skipped', 'failed']),
            'enrollerResults' => $this->resultsOf($result, 'enrollerResults'),
            'enrollerSummary' => $this->outcomeCounts($this->resultsOf($result, 'enrollerResults'), ['added', 'kept', 'skipped', 'failed']),
            'source' => $this->source($result),
            'errorMessage' => $job->getErrorMessage(),
            'linkedRecords' => $this->linkedRecords($result),
            'failureKind' => is_string($result[RecipeImportJobExecutor::FAILURE_KIND_RESULT_KEY] ?? null) ? $result[RecipeImportJobExecutor::FAILURE_KIND_RESULT_KEY] : null,
            'dateCreated' => $job->getCreatedDate()->format(\DateTime::ATOM),
        ];
    }

    /**
     * The existing records the import was linked to, as setup wrote them,
     * in recipe order. Empty for an import without variables.
     *
     * @param array<mixed> $result
     * @return list<array{key: string, name: string, type: string, id: int, recordName: string}>
     */
    protected function linkedRecords(array $result): array
    {
        $rows = [];

        foreach (is_array($result[RecipeImportJobExecutor::LINKED_RECORDS_RESULT_KEY] ?? null) ? $result[RecipeImportJobExecutor::LINKED_RECORDS_RESULT_KEY] : [] as $row) {
            if (!is_array($row) || !is_numeric($row['id'] ?? null)) {
                continue;
            }

            $rows[] = [
                'key' => (string) ($row['key'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'type' => (string) ($row['type'] ?? ''),
                'id' => (int) $row['id'],
                'recordName' => (string) ($row['recordName'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * What happened to each collaborator the recipe named, in recipe order.
     *
     * @param array<mixed> $result
     * @return list<array<string, mixed>>
     */
    protected function collaboratorResults(array $result): array
    {
        $results = $result['collaboratorResults'] ?? null;

        return is_array($results) ? array_values(array_filter($results, 'is_array')) : [];
    }

    /**
     * How many collaborators were added, updated, skipped, failed and
     * emailed.
     *
     * @param list<array<string, mixed>> $results
     * @return array{added: int, updated: int, skipped: int, failed: int, emailed: int}
     */
    protected function collaboratorSummary(array $results): array
    {
        $summary = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'emailed' => 0];

        foreach ($results as $row) {
            $outcome = $row['outcome'] ?? null;

            if (is_string($outcome) && isset($summary[$outcome]) && $outcome !== 'emailed') {
                $summary[$outcome]++;
            }

            if (($row['emailed'] ?? null) === 'queued') {
                $summary['emailed']++;
            }
        }

        return $summary;
    }

    /**
     * The results kept under a name, in recipe order.
     *
     * @param array<mixed> $result
     * @return list<array<string, mixed>>
     */
    protected function resultsOf(array $result, string $name): array
    {
        $results = $result[$name] ?? null;

        return is_array($results) ? array_values(array_filter($results, 'is_array')) : [];
    }

    /**
     * How many entries had each outcome: added, updated, skipped and failed
     * unless the stanza has outcomes of its own, as enrollers and condition
     * sets have `kept` in place of `updated`.
     *
     * @param list<array<string, mixed>> $results
     * @param list<string> $outcomes
     * @return array<string, int>
     */
    protected function outcomeCounts(array $results, array $outcomes = ['added', 'updated', 'skipped', 'failed']): array
    {
        $counts = array_fill_keys($outcomes, 0);

        foreach ($results as $row) {
            $outcome = $row['outcome'] ?? null;

            if (is_string($outcome) && isset($counts[$outcome])) {
                $counts[$outcome]++;
            }
        }

        return $counts;
    }

    /**
     * Where the recipe came from, such as a CSV file and how its columns
     * were mapped, when the caller said.
     *
     * @param array<mixed> $result
     * @return array<string, mixed>|null
     */
    protected function source(array $result): ?array
    {
        $source = $result['source'] ?? null;

        /** @var array<string, mixed>|null $source */
        return is_array($source) ? $source : null;
    }

    /**
     * Lean projection for the list endpoint — skips the result map and
     * adds completedDate, since the list cares about timing not about
     * what got created.
     *
     * @return array<string, mixed>
     */
    public function toListItem(Job $job): array
    {
        $progress = $job->getProgress();
        return [
            'jobId' => $job->getJobId(),
            'status' => $job->getStatus(),
            'totalItems' => $job->getTotalItems(),
            'processedItems' => $job->getProcessedItems(),
            'failedItems' => $job->getFailedItems(),
            'perStanzaTotals' => is_array($progress['perStanzaTotals'] ?? null) ? $progress['perStanzaTotals'] : [],
            'perStanzaProcessed' => is_array($progress['perStanzaProcessed'] ?? null) ? $progress['perStanzaProcessed'] : [],
            'dateCreated' => $job->getCreatedDate()->format(\DateTime::ATOM),
            'completedDate' => $job->getCompletedDate()?->format(\DateTime::ATOM),
            'errorMessage' => $job->getErrorMessage(),
            'source' => $this->source($job->getResult()),
        ];
    }
}
