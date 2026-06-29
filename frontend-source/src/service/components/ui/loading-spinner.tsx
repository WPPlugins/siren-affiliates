import { cn } from '@service/components/lib/utils'
import sirenAnimatedDark from '@/assets/siren-animated-dark.svg'
import sirenAnimatedLight from '@/assets/siren-animated-light.svg'

interface LoadingSpinnerProps {
  label?: string
  size?: number
  className?: string
}

export function LoadingSpinner({ label = 'Loading...', size = 56, className }: LoadingSpinnerProps) {
  return (
    <div
      role="status"
      aria-live="polite"
      className={cn('flex flex-col items-center gap-3 text-muted-foreground', className)}
    >
      <div style={{ width: size, height: size }} className="relative">
        <img
          src={sirenAnimatedDark}
          alt=""
          aria-hidden="true"
          className="h-full w-full object-contain dark:hidden"
        />
        <img
          src={sirenAnimatedLight}
          alt=""
          aria-hidden="true"
          className="hidden h-full w-full object-contain dark:block"
        />
      </div>
      {label && <span className="text-sm">{label}</span>}
    </div>
  )
}
