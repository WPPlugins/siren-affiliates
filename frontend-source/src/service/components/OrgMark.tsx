import { useState, type ReactNode } from 'react'
import { cn } from '@service/components/lib/utils'

/**
 * An org's mark: its logo when it has one, or its initials in a gray square
 * (Alex, 2026-11-13 19:52, A-LOGO). One component for every place Siren
 * Cloud shows an org beside its name. It lives under `service/components`
 * so the admin app's org switcher can use it as well as the portal (A232).
 *
 * | Where | Size | Where the logo URL comes from |
 * | --- | --- | --- |
 * | The portal sidebar's org rows | `row` (16 px) | `logoUrl` on each org of GET /auth/org-menu |
 * | My organizations' current rows | `list` (32 px) | `logoUrl` on each current row of GET /auth/my-orgs |
 * | My organizations' past rows | `list` | none: a past row keeps the name it had when she left, so it draws initials (A231) |
 * | Analytics' By organization rows | `row` | `logoUrl` on each `byOrg` row of GET /auth/dashboard |
 * | Notice rows and the open notice | `row` | `source.logoUrl` on each notice of GET /auth/notices |
 * | Get my link's org picker | `row` | the org menu's `logoUrl`, already loaded |
 * | The admin's org switcher | `switcher` | `orgLogoUrl` on each membership of GET /auth/memberships (logo lane) |
 *
 * Every one of those answers is person data or central data. The logo sits
 * on the central org row beside the org's name (A227), which every one of
 * those routes already reads, so no route reads an org's own records to find
 * it.
 *
 * - The `switcher` size is the admin switcher's own 20 px square with one letter, kept as it was before logos.
 * - The square is `rounded-md bg-muted text-muted-foreground` with the
 *   initials from {@link orgInitials} at `font-semibold`.
 * - A logo draws in the same square with `object-contain`. A logo that fails
 *   to load falls back to the initials, with no broken-image icon.
 * - Only an address {@link orgLogoAddress} accepts draws as an image.
 *   Anything else draws initials.
 * - The mark is decorative (`aria-hidden`, empty `alt`): the org's name is
 *   always written beside it.
 *
 * Packet pkt/1075-v2-org-mark.
 */

export type OrgMarkSize = 'row' | 'list' | 'switcher'

export interface OrgMarkProps {
  orgName: string
  /** The org's logo address from the central org row, or null or absent for initials. */
  logoUrl?: string | null
  size?: OrgMarkSize
  className?: string
}

/**
 * At most two letters, the first of each of the first two words, upper case.
 * "?" for a blank name. Moves here from the org panel's figures, which retire
 * with the panel.
 */
export function orgInitials(name: string): string {
  const letters = name
    .split(/\s+/)
    .filter((word) => word !== '')
    .slice(0, 2)
    .map((word) => Array.from(word)[0]?.toUpperCase() ?? '')
    .join('')

  return letters === '' ? '?' : letters
}

export function orgLogoAddress(logoUrl: string | null | undefined): string | null {
  const address = (logoUrl ?? '').trim()
  if (address === '') {
    return null
  }

  if (address.startsWith('/')) {
    const second = address.charAt(1)
    return second === '/' || second === '\\' ? null : address
  }

  try {
    const parsed = new URL(address)
    return parsed.protocol === 'https:' ? parsed.href : null
  } catch {
    return null
  }
}

const SIZES: Record<OrgMarkSize, string> = {
  row: 'h-4 w-4 text-[8px]',
  list: 'h-8 w-8 text-xs',
  // The admin org switcher's square as it always was: 20 px, `rounded`, one bold letter in the row's own text color.
  switcher: 'h-5 w-5 rounded text-[10px] font-bold text-inherit',
}

export function OrgMark({ orgName, logoUrl, size = 'row', className }: OrgMarkProps): ReactNode {
  const address = orgLogoAddress(logoUrl)
  const [failed, setFailed] = useState<string | null>(null)
  const showLogo = address !== null && failed !== address

  return (
    <span
      aria-hidden="true"
      className={cn(
        'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted font-semibold text-muted-foreground',
        SIZES[size],
        className,
      )}
    >
      {showLogo ? (
        <img src={address} alt="" className="h-full w-full object-contain" onError={() => setFailed(address)} />
      ) : (
        size === 'switcher' ? Array.from(orgInitials(orgName))[0] : orgInitials(orgName)
      )}
    </span>
  )
}
