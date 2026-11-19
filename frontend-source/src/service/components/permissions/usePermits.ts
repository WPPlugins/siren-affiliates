import { usePlatform, type GrantAction, type Permission, type PermissionCheck } from '@service/contexts/platform'

/**
 * The one place a screen asks what the person's role may do. Every action a
 * screen offers, such as a create, edit, delete, approve or send, names the
 * permission it needs, and the screen leaves out what the role lacks.
 *
 * The answer comes from the platform: Siren Cloud reads the session's grants,
 * and WordPress allows everything. It only decides what a screen shows. The
 * server checks every request on its own.
 */
export function usePermits(): PermissionCheck {
  // A context built without a check, such as a test's stand-in, allows
  // everything, as the default context does.
  return usePlatform().permits ?? permitEverything
}

const permitEverything: PermissionCheck = () => true

/** Whether the person's role may take one action on one target. */
export function useCan(action: GrantAction, target: string): boolean {
  return usePermits()(action, target)
}

/** Whether a check allows every permission in a list. An empty list is allowed. */
export function allowsAll(permits: PermissionCheck, required: Permission | Permission[]): boolean {
  const list = Array.isArray(required) ? required : [required]
  return list.every(({ action, target }) => permits(action, target))
}

/** The items whose required permission the person's role holds, such as a list of bulk actions. */
export function usePermitted<T extends { requires: Permission | Permission[] }>(items: T[]): T[] {
  const permits = usePermits()
  return items.filter((item) => allowsAll(permits, item.requires))
}
