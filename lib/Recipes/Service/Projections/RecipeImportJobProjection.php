<?php

namespace Siren\Recipes\Service\Projections;

use Siren\Jobs\Core\Models\Job;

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
            'errorMessage' => $job->getErrorMessage(),
            'dateCreated' => $job->getCreatedDate()->format(\DateTime::ATOM),
        ];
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
        ];
    }
}
