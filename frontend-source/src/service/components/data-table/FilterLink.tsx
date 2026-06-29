import * as React from 'react'
import { useLocation } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { cn } from '@service/components/lib/utils'

export interface FilterLinkProps {
  children: React.ReactNode
  filterKey: string
  filterValue: string
  basePath?: string
  className?: string
}

export function FilterLink({
  children,
  filterKey,
  filterValue,
  basePath,
  className,
}: FilterLinkProps) {
  const location = useLocation()

  // Use provided basePath or current path
  const path = basePath || location.pathname

  // Build URL with filter parameter
  const searchParams = new URLSearchParams()
  searchParams.set(filterKey, filterValue)
  const href = `${path}?${searchParams.toString()}`

  return (
    <Link
      to={href}
      className={cn(
        'text-primary hover:underline cursor-pointer',
        className
      )}
    >
      {children}
    </Link>
  )
}

FilterLink.displayName = 'FilterLink'

export interface NavigationLinkProps {
  children: React.ReactNode
  to: string
  className?: string
}

export function NavigationLink({
  children,
  to,
  className,
}: NavigationLinkProps) {
  return (
    <Link
      to={to}
      className={cn(
        'text-primary hover:underline cursor-pointer',
        className
      )}
    >
      {children}
    </Link>
  )
}

NavigationLink.displayName = 'NavigationLink'
