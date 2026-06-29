/**
 * Global TypeScript type augmentations for WordPress platform.
 *
 * This file declares the Window interface extensions used by React apps
 * embedded in WordPress admin pages.
 */

import type { CollaboratorSirenConfig, BaseSirenConfig } from '@core/types/collaborator-dashboard'

/**
 * Union type representing all possible sirenConfig shapes.
 * Admin screens use BaseSirenConfig, collaborator screens use CollaboratorSirenConfig.
 */
export type SirenConfig = BaseSirenConfig | CollaboratorSirenConfig

/**
 * Type guard to check if sirenConfig is a CollaboratorSirenConfig.
 * Use this in collaborator dashboard screens to access collaborator-specific properties.
 */
export function isCollaboratorConfig(config: SirenConfig | undefined): config is CollaboratorSirenConfig {
  return config !== undefined && 'collaboratorId' in config
}

declare global {
  interface Window {
    /**
     * Configuration object injected by WordPress via wp_localize_script.
     * Contains API base URL, nonce, and screen-specific config.
     */
    sirenConfig?: SirenConfig
  }
}

export {}
