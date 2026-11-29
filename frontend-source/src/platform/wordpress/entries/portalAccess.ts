import type { SirenConfig } from '../types'
import { isCollaboratorConfig } from '../types'

export type PortalAccess = { kind: 'portal' } | { kind: 'status'; status: string } | { kind: 'none' }

/**
 * What the standalone portal draws for the signed-in account.
 *
 * A status that is not active comes first, with or without a collaborator
 * id. On Plus and Pro the server sends the status alone for a person the
 * role policy refuses whose record is not active, such as an applicant
 * still waiting or a person a manager deactivated, so they read their
 * status screen. With no collaborator id after that, the page says "No
 * Access". Otherwise it draws the portal.
 */
export function portalAccess(config: SirenConfig | undefined): PortalAccess {
  const status = config?.collaboratorStatus
  if (status && status !== 'active') {
    return { kind: 'status', status }
  }
  if (!isCollaboratorConfig(config)) {
    return { kind: 'none' }
  }
  return { kind: 'portal' }
}
