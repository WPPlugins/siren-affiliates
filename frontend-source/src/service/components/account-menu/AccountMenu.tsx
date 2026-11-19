import { useState } from 'react'
import { ChevronsUpDown } from 'lucide-react'
import { cn } from '@service/components/lib/utils'
import { orgLogoAddress } from '@service/components/OrgMark'
import {
  Button,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuTrigger,
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui'

/** A label for a control on a collapsed sidebar rail, where its text is hidden. */
export function RailTooltip({ label, show, children }: { label: string; show: boolean; children: React.ReactElement }) {
  if (!show) return children

  return (
    <Tooltip delayDuration={200}>
      <TooltipTrigger asChild>{children}</TooltipTrigger>
      <TooltipContent side="right">{label}</TooltipContent>
    </Tooltip>
  )
}

export interface AccountMenuProps {
  /** Whether the sidebar is collapsed to icons. The trigger then shows only the initial. */
  isCollapsed: boolean
  /** The name on the trigger, such as the organization or the person. */
  name: string
  /** The letter in the trigger's square. Defaults to the name's first letter. */
  initial?: string
  /** A logo for the trigger's square, such as the organization's. It draws only when its address is allowed and loads, and the letter shows otherwise. */
  logoUrl?: string | null
  /** The first line at the top of the open menu. */
  title: string
  /** The second line at the top of the open menu, such as the email address. */
  subtitle?: string
  /** Holds the menu open, for the product tour. The menu is then not modal. */
  forceOpen?: boolean
  /** Content at the very top of the open menu. It makes the menu scroll before it leaves a short screen. */
  menuTop?: React.ReactNode
  /** The menu's sections and items. */
  children: React.ReactNode
  /**
   * The place the notice bell sits, beside the trigger (hidden when the rail
   * is collapsed). Portal v2 keeps it empty until the notice inbox exists
   * (A19), so the menu draws as before until something fills it. See `portal-v2/noticeFeed.ts` for the feed it will read.
   */
  noticeSlot?: React.ReactNode
}

/**
 * The account menu at the bottom of a sidebar: a button with the account's
 * name that opens a menu of account pages, settings and sign out. The admin
 * dashboard and the collaborator portal both use it, each with its own items.
 */
export function AccountMenu({
  isCollapsed,
  name,
  initial,
  logoUrl,
  title,
  subtitle,
  forceOpen = false,
  menuTop,
  children,
  noticeSlot,
}: AccountMenuProps) {
  const [open, setOpen] = useState(false)
  const address = orgLogoAddress(logoUrl)
  const [failedLogo, setFailedLogo] = useState<string | null>(null)
  const letter = (initial ?? name.trim().charAt(0) ?? 'S').toUpperCase() || 'S'

  const menu = (
    <TooltipProvider>
      {/* The product tour holds the menu open while it shows the pages in it. It is not modal then, so the tour's own popover keeps the keyboard. */}
      <DropdownMenu open={forceOpen || open} onOpenChange={(next) => !forceOpen && setOpen(next)} modal={!forceOpen}>
        <RailTooltip label={name} show={isCollapsed}>
          <DropdownMenuTrigger asChild>
            <Button
              variant="ghost"
              size="sm"
              aria-label={isCollapsed ? name : undefined}
              data-tour="account-menu"
              className={cn('h-9 w-full', isCollapsed ? 'justify-center px-0' : 'justify-between px-2.5')}
            >
              <span className={cn('flex items-center gap-2 truncate', isCollapsed && 'justify-center')}>
                <span className="flex h-5 w-5 items-center justify-center overflow-hidden rounded bg-primary/10 text-[10px] font-bold text-primary flex-shrink-0">
                  {address !== null && failedLogo !== address ? (
                    <img src={address} alt="" className="h-full w-full object-contain" onError={() => setFailedLogo(address)} />
                  ) : (
                    letter
                  )}
                </span>
                {!isCollapsed && <span className="truncate text-[13px]">{name}</span>}
              </span>
              {!isCollapsed && <ChevronsUpDown className="h-3.5 w-3.5 flex-shrink-0 text-muted-foreground" />}
            </Button>
          </DropdownMenuTrigger>
        </RailTooltip>
        <DropdownMenuContent
          side={isCollapsed ? 'right' : 'top'}
          align={isCollapsed ? 'end' : 'start'}
          className={cn('w-56', menuTop && 'max-h-[var(--radix-dropdown-menu-content-available-height)] overflow-y-auto')}
        >
          {menuTop}
          <DropdownMenuLabel className="font-normal">
            <div className="flex flex-col space-y-1">
              <p className="text-sm font-medium leading-none">{title}</p>
              {subtitle && <p className="text-xs leading-none text-muted-foreground">{subtitle}</p>}
            </div>
          </DropdownMenuLabel>
          {children}
        </DropdownMenuContent>
      </DropdownMenu>
    </TooltipProvider>
  )

  // Nothing fills the slot until the notice inbox exists, so the menu draws as it always has.
  if (!noticeSlot) return menu

  return (
    <div className="flex items-center gap-1">
      <div className="min-w-0 flex-1">{menu}</div>
      {!isCollapsed && noticeSlot}
    </div>
  )
}
