import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { ChevronDown } from 'lucide-react'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuTrigger,
} from '@service/components/ui'
import { isPageActive, type SidebarGroup } from './groups'

/**
 * A badge beside a page, keyed by route path. A number is a count, such as how
 * many applications wait, and nothing shows for zero. Text is a label, such as
 * the plan a page needs in the demo.
 */
export type NavBadges = Record<string, string | number | NavCount>

/**
 * A count with its own words and its own destination. `label` is what a
 * screen reader hears after the number, such as "failed", and `to` is where
 * the page's link goes while the count shows, so the number opens the list it
 * counts.
 */
export interface NavCount {
  count: number
  label: string
  to?: string
}

interface GroupNavProps {
  groups: SidebarGroup[]
  isCollapsed: boolean
  /** The drawer on a phone, which keeps bigger rows for fingers. */
  isDrawer: boolean
  navBadges?: NavBadges
}

function countOf(badges: NavBadges | undefined, to: string): number {
  const value = badges?.[to]
  if (typeof value === 'object' && value !== null) return value.count > 0 ? value.count : 0
  return typeof value === 'number' && value > 0 ? value : 0
}

/** What a page's link opens: the list its count counts, or the page. */
function linkTarget(badges: NavBadges | undefined, to: string): string {
  const value = badges?.[to]
  return typeof value === 'object' && value !== null && value.to && countOf(badges, to) > 0 ? value.to : to
}

/** The word after a group's count. The first page with a count of its own names it. */
function groupLabel(group: SidebarGroup, badges: NavBadges | undefined, waiting: string): string {
  for (const page of group.pages) {
    const value = badges?.[page.to]
    if (typeof value === 'object' && value !== null && countOf(badges, page.to) > 0) return value.label
  }
  return waiting
}

function groupCount(group: SidebarGroup, badges: NavBadges | undefined): number {
  return group.pages.reduce((sum, page) => sum + countOf(badges, page.to), 0)
}

/** A count, which a screen reader hears as "3 waiting". */
function CountPill({ count, label }: { count: number; label?: string }) {
  const { translate } = useTranslation()
  return (
    <span className="ml-auto min-w-[1.25rem] flex-shrink-0 rounded-full bg-badge px-1.5 py-0.5 text-center text-[10px] font-semibold leading-none text-badge-foreground tabular-nums">
      {count}
      <span className="sr-only"> {translate(label ?? 'waiting')}</span>
    </span>
  )
}

/** A text badge, such as the plan a page needs in the demo. */
function LabelBadge({ text }: { text: string }) {
  return (
    <span className="ml-auto flex-shrink-0 text-[10px] font-medium text-amber-700 dark:text-amber-400">
      {text}
    </span>
  )
}

function PageBadge({ badges, to }: { badges?: NavBadges; to: string }) {
  const value = badges?.[to]
  if (typeof value === 'string' && value !== '') return <LabelBadge text={value} />
  const count = countOf(badges, to)
  return count > 0 ? <CountPill count={count} label={typeof value === 'object' ? value.label : undefined} /> : null
}

/**
 * The name a group's button goes by. "menu" keeps it apart from a button on
 * the page with the same word, such as Create, and a count says how many wait.
 */
function groupButtonName(label: string, count: number, waiting: string): string {
  return count > 0 ? `${label} menu, ${count} ${waiting}` : `${label} menu`
}

const focusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'

/** Where the browser keeps the groups a person opened by hand. */
export const OPEN_GROUPS_STORAGE_KEY = 'siren_sidebar_open_groups'

function readOpenGroups(): string[] {
  try {
    const stored = JSON.parse(window.localStorage.getItem(OPEN_GROUPS_STORAGE_KEY) ?? '[]')
    return Array.isArray(stored) ? stored.filter((key): key is string => typeof key === 'string') : []
  } catch {
    return []
  }
}

/**
 * The groups a person opened, kept for their next visit. A browser that
 * refuses storage, such as a private window, keeps them for this page only.
 */
function useOpenGroups(): [string[], (next: string[]) => void] {
  const [opened, setOpened] = useState(readOpenGroups)

  const remember = useCallback((next: string[]) => {
    setOpened(next)
    try {
      window.localStorage.setItem(OPEN_GROUPS_STORAGE_KEY, JSON.stringify(next))
    } catch {
      // Kept for this page only.
    }
  }, [])

  return [opened, remember]
}

/**
 * The groups with their labels. A group row only opens and closes its pages,
 * and any number can be open. The group holding the current page opens on its
 * own, and the groups a person opens by hand are remembered.
 */
function ExpandedGroups({ groups, isDrawer, navBadges }: Omit<GroupNavProps, 'isCollapsed'>) {
  const { translate } = useTranslation()
  const { pathname } = useLocation()
  const currentKey = groups.find((group) => group.pages.some((page) => isPageActive(pathname, page.to)))?.key ?? null
  const [opened, remember] = useOpenGroups()
  // The current group opens when the person arrives in it, and stays shut if
  // they close it while they remain on its pages.
  const [autoKey, setAutoKey] = useState<string | null>(currentKey)

  useEffect(() => {
    setAutoKey(currentKey)
  }, [currentKey])

  const rowHeight = isDrawer ? 'h-10' : 'h-8'
  const rowText = isDrawer ? 'text-[15px]' : 'text-[13px]'
  const pageText = isDrawer ? 'text-sm' : 'text-[13px]'

  const toggle = (key: string, isOpen: boolean) => {
    if (isOpen) {
      setAutoKey((current) => (current === key ? null : current))
      remember(opened.filter((openKey) => openKey !== key))
    } else {
      remember(opened.includes(key) ? opened : [...opened, key])
    }
  }

  return (
    <ul className={cn('px-2', isDrawer ? 'space-y-0.5' : 'space-y-px')}>
      {groups.map((group) => {
        const isCurrent = group.key === currentKey
        const isOpen = opened.includes(group.key) || autoKey === group.key
        // Closed, the row adds up its pages' counts. Open, each page shows its own.
        const count = isOpen ? 0 : groupCount(group, navBadges)
        const regionId = `sidebar-group-${group.key}`
        const label = translate(group.label)
        const Icon = group.icon

        return (
          <li key={group.key} data-tour={`nav-${group.key}`}>
            <button
              type="button"
              aria-expanded={isOpen}
              aria-controls={isOpen ? regionId : undefined}
              aria-label={groupButtonName(label, count, translate(groupLabel(group, navBadges, 'waiting')))}
              onClick={() => toggle(group.key, isOpen)}
              className={cn(
                'flex w-full items-center gap-2.5 rounded-md px-2.5 text-left transition-colors hover:bg-accent hover:text-accent-foreground',
                rowHeight,
                rowText,
                isCurrent ? 'font-medium text-foreground' : 'text-muted-foreground',
                focusRing
              )}
            >
              <Icon className="h-4 w-4 flex-shrink-0" aria-hidden="true" />
              <span className="truncate">{label}</span>
              {count > 0 && <CountPill count={count} label={groupLabel(group, navBadges, 'waiting')} />}
              <ChevronDown
                className={cn('h-3.5 w-3.5 flex-shrink-0 transition-transform', count > 0 ? 'ml-1' : 'ml-auto', isOpen && 'rotate-180')}
                aria-hidden="true"
              />
            </button>
            {isOpen && (
              <ul
                id={regionId}
                aria-label={label}
                className="relative mt-px mb-1 space-y-px before:absolute before:bottom-1 before:left-[1.05rem] before:top-1 before:w-px before:bg-border"
              >
                {group.pages.map((page) => {
                  const isActive = isPageActive(pathname, page.to)
                  return (
                    <li key={page.to}>
                      <Link
                        to={linkTarget(navBadges, page.to)}
                        aria-current={isActive ? 'page' : undefined}
                        data-tour-page={page.to}
                        data-tour={`nav-link-${page.to.replace(/^\//, '').replace(/\//g, '-')}`}
                        className={cn(
                          'flex items-center gap-2 rounded-md pl-9 pr-2.5 transition-colors hover:bg-accent hover:text-accent-foreground',
                          rowHeight,
                          pageText,
                          isActive ? 'bg-accent text-accent-foreground font-medium' : 'text-muted-foreground',
                          focusRing
                        )}
                      >
                        <span className="truncate">{translate(page.label)}</span>
                        <PageBadge badges={navBadges} to={page.to} />
                      </Link>
                    </li>
                  )
                })}
              </ul>
            )}
          </li>
        )
      })}
    </ul>
  )
}

/** How long the pointer may be away from a flyout before it closes. */
const FLYOUT_CLOSE_DELAY = 150

/**
 * One group on the collapsed rail. Its icon opens a menu of the group's
 * pages on hover, click, Enter or ArrowDown. Escape closes it and returns to
 * the icon.
 */
function GroupFlyout({ group, isCurrent, navBadges }: { group: SidebarGroup; isCurrent: boolean; navBadges?: NavBadges }) {
  const { translate } = useTranslation()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  // A menu the pointer opened closes when the pointer leaves, and puts focus
  // back where it was rather than on the icon.
  const openedByHover = useRef(false)
  const focusBeforeHover = useRef<Element | null>(null)
  const triggerRef = useRef<HTMLButtonElement>(null)
  const closeTimer = useRef<number | undefined>(undefined)

  useEffect(() => () => window.clearTimeout(closeTimer.current), [])

  const onPointerEnter = (event: React.PointerEvent) => {
    if (event.pointerType !== 'mouse') return
    window.clearTimeout(closeTimer.current)
    if (!open) {
      openedByHover.current = true
      focusBeforeHover.current = document.activeElement
      setOpen(true)
    }
  }
  const onPointerLeave = (event: React.PointerEvent) => {
    if (event.pointerType !== 'mouse' || !openedByHover.current) return
    window.clearTimeout(closeTimer.current)
    closeTimer.current = window.setTimeout(() => setOpen(false), FLYOUT_CLOSE_DELAY)
  }

  const count = groupCount(group, navBadges)
  const label = translate(group.label)
  const Icon = group.icon

  return (
    <DropdownMenu
      open={open}
      modal={false}
      onOpenChange={(next) => {
        window.clearTimeout(closeTimer.current)
        if (next) openedByHover.current = false
        setOpen(next)
      }}
    >
      <DropdownMenuTrigger asChild>
        <button
          ref={triggerRef}
          type="button"
          aria-label={groupButtonName(label, count, translate(groupLabel(group, navBadges, 'waiting')))}
          data-current={isCurrent ? 'true' : undefined}
          onPointerEnter={onPointerEnter}
          onPointerLeave={onPointerLeave}
          onPointerDown={(event) => {
            // A click on a menu the pointer already opened keeps it open, where
            // the trigger would otherwise toggle it shut.
            if (open && openedByHover.current) {
              event.preventDefault()
              openedByHover.current = false
            }
          }}
          className={cn(
            'relative flex h-8 w-full items-center justify-center rounded-md transition-colors',
            'hover:bg-accent hover:text-accent-foreground data-[state=open]:bg-accent',
            isCurrent ? 'bg-accent text-accent-foreground' : 'text-muted-foreground',
            focusRing
          )}
        >
          <Icon className="h-4 w-4" />
          {count > 0 && <span className="absolute right-3 top-1.5 h-2 w-2 rounded-full bg-badge" aria-hidden="true" />}
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent
        side="right"
        align="start"
        sideOffset={8}
        className="w-52"
        onPointerEnter={onPointerEnter}
        onPointerLeave={onPointerLeave}
        onPointerDownOutside={(event) => {
          // A press on the icon is the trigger's to handle, not a press outside the menu.
          if (event.target instanceof Node && triggerRef.current?.contains(event.target)) event.preventDefault()
        }}
        onCloseAutoFocus={(event) => {
          if (!openedByHover.current) return
          event.preventDefault()
          const before = focusBeforeHover.current
          if (before instanceof HTMLElement && before.isConnected) before.focus({ preventScroll: true })
        }}
      >
        <DropdownMenuLabel className="text-xs text-muted-foreground">{label}</DropdownMenuLabel>
        {group.pages.map((page) => {
          const isActive = isPageActive(pathname, page.to)
          return (
            <DropdownMenuItem key={page.to} asChild className={cn('cursor-pointer text-[13px]', isActive && 'bg-accent font-medium')}>
              <Link to={linkTarget(navBadges, page.to)} aria-current={isActive ? 'page' : undefined}>
                <span className="truncate">{translate(page.label)}</span>
                <PageBadge badges={navBadges} to={page.to} />
              </Link>
            </DropdownMenuItem>
          )
        })}
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

/** The collapsed rail: one icon per group, each opening its pages. */
function CollapsedGroups({ groups, navBadges }: Pick<GroupNavProps, 'groups' | 'navBadges'>) {
  const { pathname } = useLocation()
  const currentKey = groups.find((group) => group.pages.some((page) => isPageActive(pathname, page.to)))?.key

  return (
    <ul className="space-y-px px-2">
      {groups.map((group) => (
        <li key={group.key} data-tour={`nav-${group.key}`}>
          <GroupFlyout group={group} isCurrent={group.key === currentKey} navBadges={navBadges} />
        </li>
      ))}
    </ul>
  )
}

export function GroupNav({ groups, isCollapsed, isDrawer, navBadges }: GroupNavProps) {
  return isCollapsed
    ? <CollapsedGroups groups={groups} navBadges={navBadges} />
    : <ExpandedGroups groups={groups} isDrawer={isDrawer} navBadges={navBadges} />
}
