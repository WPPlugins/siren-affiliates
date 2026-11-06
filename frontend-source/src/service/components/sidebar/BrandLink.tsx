import type { MouseEventHandler, ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

interface BrandLinkProps {
  className?: string
  onClick?: MouseEventHandler<HTMLAnchorElement>
  children: ReactNode
}

/**
 * The "Siren" brand in the corner of the app, which goes to the dashboard.
 *
 * The dashboard is the index route of every shell that draws this corner, so
 * it is the only way back to that screen. The link goes through the router,
 * so the page doesn't reload.
 */
export function BrandLink({ className, onClick, children }: BrandLinkProps) {
  const { translate } = useTranslation()

  return (
    <Link
      to="/"
      aria-label={translate('Siren dashboard')}
      onClick={onClick}
      className={cn(
        'rounded-sm transition-opacity hover:opacity-80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
        className
      )}
    >
      {children}
    </Link>
  )
}
