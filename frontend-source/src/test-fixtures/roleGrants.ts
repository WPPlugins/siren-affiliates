import sessionGrants from './session-grants.json'
import type { GrantAction, PermissionCheck } from '@service/contexts/platform'

/**
 * What GET /auth/me reports as `grants` for each Siren Cloud role, copied from
 * the server's grant table (lib/Roles/Grants/RoleGrants.php). The PHP test
 * SessionGrantsFixtureTest fails when the table and this copy part, so the
 * screens' tests always ask about the grants the server really sends.
 */
export type FixtureRole = keyof typeof sessionGrants

export const STAFF_ROLES = ['admin', 'platform_manager', 'program_manager', 'payout_manager', 'viewer'] as const

export interface FixtureGrant {
  action: GrantAction
  target: string
}

/** The grants a role's session reports. */
export function grantsFor(role: FixtureRole): FixtureGrant[] {
  return sessionGrants[role] as FixtureGrant[]
}

/** A permission check that answers as a session of the role would, for a PlatformProvider in a test. */
export function permitsFor(role: FixtureRole): PermissionCheck {
  const grants = grantsFor(role)
  return (action, target) => grants.some((grant) => grant.action === action && grant.target === target)
}

/**
 * Signs a Siren Cloud test session in as a role: the tokens, the stored user
 * and org, and the grants a session check stores.
 */
export function signInWithGrants(role: FixtureRole): void {
  localStorage.setItem('siren_access_token', 'token')
  localStorage.setItem('siren_user', JSON.stringify({ id: 1, email: 'a@b.test', role, status: 'active' }))
  localStorage.setItem('siren_current_org', JSON.stringify({ orgId: 4, orgName: 'Acme', orgSlug: 'acme', role }))
  localStorage.setItem('siren_grants', JSON.stringify(grantsFor(role)))
}
