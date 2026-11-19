import type { ReactNode } from 'react'
import type { Permission } from '@service/contexts/platform'
import { allowsAll, usePermits } from './usePermits'

interface PermittedProps {
  /** What the children need. A list needs every permission in it. */
  requires: Permission | Permission[]
  /** What shows instead when the role lacks it. Nothing by default. */
  fallback?: ReactNode
  children: ReactNode
}

/**
 * Shows its children only when the person's role holds what they need, such
 * as an Add button that needs `create` on `program`.
 */
export function Permitted({ requires, fallback = null, children }: PermittedProps) {
  const permits = usePermits()
  return <>{allowsAll(permits, requires) ? children : fallback}</>
}
