<?php

namespace Siren\Utilities\Core\Models;

/**
 * Immutable envelope returned by {@see \Siren\Utilities\Service\Services\StatusReportService::collect()}.
 *
 * Carries the generation timestamp and the list of contributed sections.
 * Shape mirrors the WooCommerce Status pattern so the admin UI can render
 * one card per section.
 */
final class StatusReport
{
    public readonly string $generatedAt;

    /** @var list<StatusSection> */
    public readonly array $sections;

    /**
     * @param list<StatusSection> $sections
     */
    public function __construct(string $generatedAt, array $sections)
    {
        $this->generatedAt = $generatedAt;
        $this->sections = $sections;
    }
}
