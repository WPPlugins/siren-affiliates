import { Pencil, Trash2 } from 'lucide-react'
import { Button } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

export interface HoverActionsProps {
  visible: boolean
  onEdit?: () => void
  onDelete?: () => void
  className?: string
}

export function HoverActions({
  visible,
  onEdit,
  onDelete,
  className,
}: HoverActionsProps) {
  const { translate } = useTranslation()
  if (!onEdit && !onDelete) {
    return null
  }

  return (
    <div
      className={cn(
        'flex gap-1 justify-end transition-opacity',
        visible ? 'opacity-100' : 'opacity-0',
        className
      )}
    >
      {onEdit && (
        <Button
          variant="ghost"
          size="icon"
          onClick={(e) => {
            e.stopPropagation()
            onEdit()
          }}
          className="h-8 w-8 hover:bg-transparent hover:border hover:border-current"
        >
          <Pencil className="h-4 w-4" />
          <span className="sr-only">{translate('Edit')}</span>
        </Button>
      )}
      {onDelete && (
        <Button
          variant="ghost"
          size="icon"
          onClick={(e) => {
            e.stopPropagation()
            onDelete()
          }}
          className="h-8 w-8 text-destructive hover:text-destructive hover:bg-transparent hover:border hover:border-destructive"
        >
          <Trash2 className="h-4 w-4" />
          <span className="sr-only">{translate('Delete')}</span>
        </Button>
      )}
    </div>
  )
}

HoverActions.displayName = 'HoverActions'
