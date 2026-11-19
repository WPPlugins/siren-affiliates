import { Plus, X } from 'lucide-react'
import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'

/** One thing a record can be added to, such as Programs, and what is added so far. */
export interface AddToSection {
  id: string
  /** The button's label, such as "Programs". */
  label: string
  /** What was added, shown beside the row with a way to take each back out. */
  added: { id: number | string; name: string; onRemove: () => void }[]
  /** Opens the picker for this section. */
  onOpen: () => void
}

/**
 * A row of buttons, one per kind of thing a new record can be added to, with
 * what was added listed under the row so it can still be seen and removed
 * before the record is saved. The pickers themselves belong to the caller.
 */
export function AddToRow({ sections }: { sections: AddToSection[] }) {
  const { translate } = useTranslation()
  const withChips = sections.filter((section) => section.added.length > 0)

  return (
    <div className="space-y-3">
      <div role="group" aria-label={translate('Add to')} className="flex flex-wrap items-center gap-2">
        <span className="text-sm font-medium" aria-hidden="true">
          {translate('Add to')}
        </span>
        {sections.map((section) => (
          <Button key={section.id} type="button" variant="outline" size="sm" onClick={section.onOpen}>
            <Plus className="h-4 w-4 mr-1" aria-hidden="true" />
            {section.added.length > 0 ? `${section.label} (${section.added.length})` : section.label}
          </Button>
        ))}
      </div>

      {withChips.length > 0 ? (
        <div data-testid="added-to" className="space-y-2">
          {withChips.map((section) => (
            <div key={section.id} className="flex flex-wrap items-center gap-2">
              <span className="w-24 shrink-0 text-xs text-muted-foreground">{section.label}</span>
              {section.added.map((item) => (
                <span
                  key={item.id}
                  className="inline-flex items-center gap-1 rounded-full border bg-muted/50 py-0.5 pl-3 pr-1 text-sm"
                >
                  <span className="break-words">{item.name}</span>
                  <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="h-6 w-6 rounded-full"
                    aria-label={translate('Remove %s').replace('%s', item.name)}
                    onClick={item.onRemove}
                  >
                    <X className="h-3 w-3" aria-hidden="true" />
                  </Button>
                </span>
              ))}
            </div>
          ))}
        </div>
      ) : null}
    </div>
  )
}
