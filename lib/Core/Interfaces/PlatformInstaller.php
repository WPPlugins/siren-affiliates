<?php

namespace Siren\Core\Interfaces;

/**
 * Runs Siren's table installer chain against the already-booted container.
 *
 * Distinct from {@see \Siren\Application\Application::install()} which
 * bootstraps a fresh container for first-time activation. This contract is
 * meant for in-request invocations (e.g. version-bump healing) where creating
 * a second container would double-bind WordPress hooks and swap facade
 * references on the current thread.
 */
interface PlatformInstaller
{
    /**
     * Create any Siren tables that don't exist, using the current container.
     *
     * Safe to call on every request — the underlying strategy uses
     * `CREATE TABLE IF NOT EXISTS`.
     */
    public function install(): void;
}
