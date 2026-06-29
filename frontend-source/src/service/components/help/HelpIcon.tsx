import * as React from 'react'
import { HelpCircle } from 'lucide-react'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

interface HelpIconProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  size?: 'sm' | 'md'
}

/**
 * Standardized info icon button for triggering help content.
 * Used as a trigger for HelpTooltip or standalone.
 */
export const HelpIcon = React.forwardRef<HTMLButtonElement, HelpIconProps>(
  ({ className, size = 'sm', ...props }, ref) => {
    const sizeClasses = size === 'sm' ? 'h-4 w-4' : 'h-5 w-5'
    const { translate } = useTranslation()

    return (
      <button
        ref={ref}
        type="button"
        className={cn(
          'inline-flex items-center justify-center rounded-full text-muted-foreground hover:text-foreground focus:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
          className
        )}
        {...props}
      >
        <HelpCircle className={sizeClasses} />
        <span className="sr-only">{translate('Help')}</span>
      </button>
    )
  }
)

HelpIcon.displayName = 'HelpIcon'
