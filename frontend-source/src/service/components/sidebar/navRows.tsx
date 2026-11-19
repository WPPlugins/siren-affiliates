import { useCallback, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { ChevronDown } from 'lucide-react'
import { cn } from '@service/components/lib/utils'

/**
 * The sidebar's row looks, shared by the admin sidebar ({@link GroupNav}) and
 * the Siren Cloud collaborator portal's sidebar. Each look is one function or
 * one small component, so the two sidebars draw from one source and can't
 * drift apart.
 *
 * Three levels:
 *
 * | Level | What it is | Left edge | Guide line |
 * | --- | --- | --- | --- |
 * | 1 | A group row, such as Create or My organizations, or a plain top row such as Analytics | 10 px (`px-2.5`) | none |
 * | 2 | A page under a group (admin), or an org under My organizations (portal) | 36 px (`pl-9`) | at 17 px (`left-[1.05rem]`) |
 * | 3 | One org's pages under the open org (portal only) | 52 px (`pl-[3.25rem]`) | at 33 px (`left-[2.05rem]`) |
 *
 * Rows are 32 px tall with 13 px text (`h-8 text-[13px]`), and 40 px with
 * 15 px text in the phone drawer (`h-10 text-[15px]`, `text-sm` for pages), as
 * GroupNav has always drawn them. The admin sidebar must look and behave
 * exactly as it did before these pieces existed:
 * `adminSidebar.unchanged.test.tsx` pins every class it draws.
 */

/** The focus ring every sidebar row uses. */
export const NAV_FOCUS_RING = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'

export type NavLevel = 1 | 2 | 3

/**
 * - `idle`: an ordinary row.
 * - `current`: a group row whose group holds the page she is on (dark text, medium weight, no fill).
 * - `active`: the page she is on (`bg-accent text-accent-foreground font-medium`).
 */
export type NavRowState = 'idle' | 'current' | 'active'

export interface NavRowLook {
  level: NavLevel
  state: NavRowState
  /** The phone drawer, with bigger rows for fingers. */
  isDrawer: boolean
  /** A group row (a button that opens and closes), as opposed to a link to a page. */
  isGroup: boolean
}

const HOVER = 'hover:bg-accent hover:text-accent-foreground'

/** The left padding of a row, by level. Level 1 rows sit at 10 px, deeper rows are indented under their guide line. */
const ROW_INDENT: Record<NavLevel, string> = {
  1: 'px-2.5',
  2: 'pl-9 pr-2.5',
  3: 'pl-[3.25rem] pr-2.5',
}

/** The guide line's position, by level. */
const GUIDE_LEFT: Record<2 | 3, string> = {
  2: 'before:left-[1.05rem]',
  3: 'before:left-[2.05rem]',
}

/**
 * The class string of one row. For the admin's two kinds of row it answers
 * exactly the string GroupNav drew before this file existed, in the same
 * order, so the admin's rendered class attribute does not change.
 */
export function navRowClass({ level, state, isDrawer, isGroup }: NavRowLook): string {
  const height = isDrawer ? 'h-10' : 'h-8'
  const bigText = isDrawer ? 'text-[15px]' : 'text-[13px]'
  const pageText = isDrawer ? 'text-sm' : 'text-[13px]'
  const text = isGroup || level === 1 ? bigText : pageText
  const stateClass =
    state === 'active'
      ? 'bg-accent text-accent-foreground font-medium'
      : state === 'current'
        ? 'font-medium text-foreground'
        : 'text-muted-foreground'

  return [
    'flex',
    isGroup ? 'w-full' : '',
    'items-center',
    isGroup || level === 1 ? 'gap-2.5' : 'gap-2',
    'rounded-md',
    ROW_INDENT[level],
    isGroup ? 'text-left' : '',
    'transition-colors',
    HOVER,
    height,
    text,
    stateClass,
    NAV_FOCUS_RING,
  ]
    .filter(Boolean)
    .join(' ')
}

/**
 * The class string of the list that holds one level's rows: level 1 is the
 * outer list (`px-2`, 1 px or 2 px between rows), and levels 2 and 3 carry
 * their guide line.
 */
export function navListClass(level: NavLevel, isDrawer: boolean): string {
  if (level === 1) return cn('px-2', isDrawer ? 'space-y-0.5' : 'space-y-px')
  return `relative mt-px mb-1 space-y-px before:absolute before:bottom-1 ${GUIDE_LEFT[level]} before:top-1 before:w-px before:bg-border`
}

function readOpenGroups(storageKey: string): string[] {
  try {
    const stored = JSON.parse(window.localStorage.getItem(storageKey) ?? '[]')
    return Array.isArray(stored) ? stored.filter((key): key is string => typeof key === 'string') : []
  } catch {
    return []
  }
}

/**
 * The groups a person opened by hand, kept in the browser under
 * `storageKey` for their next visit. A browser that refuses storage keeps
 * them for this page only. The admin passes `OPEN_GROUPS_STORAGE_KEY`, and
 * the portal its own key, so the two never share a list.
 */
export function useOpenGroups(storageKey: string): [string[], (next: string[]) => void] {
  const [opened, setOpened] = useState(() => readOpenGroups(storageKey))

  const remember = useCallback(
    (next: string[]) => {
      setOpened(next)
      try {
        window.localStorage.setItem(storageKey, JSON.stringify(next))
      } catch {
        // Kept for this page only.
      }
    },
    [storageKey],
  )

  return [opened, remember]
}

export interface NavGroupButtonProps {
  label: string
  /** A 16 px icon, or a 16 px mark such as an org's initials. */
  icon: ReactNode
  level: NavLevel
  isOpen: boolean
  isCurrent: boolean
  isDrawer: boolean
  /** The id of the list this button opens and closes. */
  controls: string
  onToggle: () => void
  /** What a screen reader hears, such as "Create menu, 3 waiting". Defaults to the label. */
  ariaLabel?: string
  /** Drawn between the label and the chevron, such as a count. */
  trailing?: ReactNode
}

/** A group row: a button with a chevron that opens and closes its list. */
export function NavGroupButton({
  label,
  icon,
  level,
  isOpen,
  isCurrent,
  isDrawer,
  controls,
  onToggle,
  ariaLabel,
  trailing,
}: NavGroupButtonProps): ReactNode {
  return (
    <button
      type="button"
      aria-expanded={isOpen}
      aria-controls={isOpen ? controls : undefined}
      aria-label={ariaLabel ?? label}
      onClick={onToggle}
      className={navRowClass({ level, state: isCurrent ? 'current' : 'idle', isDrawer, isGroup: true })}
    >
      {icon}
      <span className="truncate">{label}</span>
      {trailing}
      <ChevronDown
        className={cn('h-3.5 w-3.5 flex-shrink-0 transition-transform', trailing ? 'ml-1' : 'ml-auto', isOpen && 'rotate-180')}
        aria-hidden="true"
      />
    </button>
  )
}

/**
 * The tour's `data-tour` attribute, left off when a row has no tour name.
 * The tour catalog's source scan (`spots.test.ts`) reads the names from the
 * callers' `dataTour` props, such as GroupNav's.
 */
function tourAttribute(name: string | undefined): Record<string, string> {
  return name === undefined ? {} : { 'data-tour': name }
}

export interface NavPageLinkProps {
  to: string
  label: string
  level: NavLevel
  isActive: boolean
  isDrawer: boolean
  /** A 16 px icon or mark before the label. Level 2 and 3 page rows in the admin draw none. */
  icon?: ReactNode
  /** Drawn after the label, such as a count, a pause mark or a lock. */
  trailing?: ReactNode
  /** Extra attributes the admin's tour reads (`data-tour`, `data-tour-page`). */
  dataTour?: string
  dataTourPage?: string
  onClick?: () => void
}

/** One page's row: a link, filled when it is the page she is on. */
export function NavPageLink({
  to,
  label,
  level,
  isActive,
  isDrawer,
  icon,
  trailing,
  dataTour,
  dataTourPage,
  onClick,
}: NavPageLinkProps): ReactNode {
  return (
    <Link
      to={to}
      aria-current={isActive ? 'page' : undefined}
      data-tour-page={dataTourPage}
      {...tourAttribute(dataTour)}
      onClick={onClick}
      className={navRowClass({ level, state: isActive ? 'active' : 'idle', isDrawer, isGroup: false })}
    >
      {icon}
      <span className="truncate">{label}</span>
      {trailing}
    </Link>
  )
}

export interface NavSubListProps {
  id?: string
  /** The list's accessible name, the group's label. */
  label: string
  level: 2 | 3
  isDrawer: boolean
  children: ReactNode
}

/** The list under an open group, with its guide line. */
export function NavSubList({ id, label, level, isDrawer, children }: NavSubListProps): ReactNode {
  return (
    <ul id={id} aria-label={label} className={navListClass(level, isDrawer)}>
      {children}
    </ul>
  )
}
