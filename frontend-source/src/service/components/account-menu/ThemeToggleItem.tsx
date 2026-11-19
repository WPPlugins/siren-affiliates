import { Moon, Sun } from 'lucide-react'
import { useTranslation } from '@service/i18n'
import { DropdownMenuItem } from '@service/components/ui'
import { useTheme } from './useTheme'

/**
 * The light and dark switch as an account menu item. The menu stays open when
 * it is chosen, so the switch can be tried both ways. Pass `isDark` and
 * `setIsDark` when the caller already holds the theme, as the admin sidebar does.
 */
export function ThemeToggleItem({ isDark, setIsDark }: { isDark?: boolean; setIsDark?: (value: boolean) => void }) {
  const own = useTheme()
  const dark = isDark ?? own.isDark
  const set = setIsDark ?? own.setIsDark
  const { translate } = useTranslation()
  const Icon = dark ? Sun : Moon

  return (
    <DropdownMenuItem
      onSelect={(event) => {
        event.preventDefault()
        set(!dark)
      }}
      className="cursor-pointer"
    >
      <Icon className="h-4 w-4" />
      <span className="ml-2">{dark ? translate('Light mode') : translate('Dark mode')}</span>
    </DropdownMenuItem>
  )
}
