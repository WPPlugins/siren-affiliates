<?php

namespace Siren\StoreRecords\Core\Interfaces;

/**
 * Whether the current org sees every integration Siren knows as a preview,
 * so its screens can be tried without connecting stores it doesn't run.
 *
 * Siren Cloud turns it on for the orgs the platform names
 * (`SIREN_INTEGRATION_PREVIEW_ORGS`). WordPress has no preview and binds
 * {@see \Siren\StoreRecords\Service\Services\NoIntegrationPreview}.
 *
 * A preview integration is marked as one
 * ({@see \Siren\StoreRecords\Core\Models\ReportedIntegration::$preview}), and
 * nothing aimed at it reaches a store.
 */
interface IntegrationPreview
{
    /**
     * Whether the preview is on for the current org.
     */
    public function isOn(): bool;
}
