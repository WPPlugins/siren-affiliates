import { useEffect, useState } from 'react'
import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { triggerEventsApi } from '@service/api/trigger-events'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { HeldTrigger } from './unavailableTriggers'

/** Turns a trigger id such as `boundCouponUsed` into words, for when no name is known. */
function idAsWords(id: string): string {
  const words = id.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').toLowerCase()
  return words.charAt(0).toUpperCase() + words.slice(1)
}

/**
 * The names of the given triggers, from the events list. A trigger that
 * isn't registered here still has a name there. Nothing is asked for while
 * there is nothing to name.
 */
function useTriggerNames(ids: string[]): Record<string, string> {
  const [names, setNames] = useState<Record<string, string>>({})
  const wanted = ids.join(',')

  useEffect(() => {
    if (wanted === '') return
    let cancelled = false
    triggerEventsApi
      .list()
      .then((list) => {
        if (cancelled) return
        setNames(Object.fromEntries((list?.events ?? []).map((e) => [e.id, e.name])))
      })
      .catch(() => {
        // The ids read as words instead.
      })
    return () => {
      cancelled = true
    }
  }, [wanted])

  return names
}

interface KeptTriggersProps {
  /** The held triggers this setup doesn't offer. */
  triggers: HeldTrigger[]
  /** Whether the person has chosen to remove this one on save. */
  isRemoved: (type: string) => boolean
  /** Marks one for removal on save, or keeps it again. */
  onRemovedChange: (type: string, removed: boolean) => void
  /** The calculations this editor knows, to name the stored one. */
  calculations?: CalculationStrategyOption[]
  idPrefix: string
}

/**
 * Triggers a program or distributor already holds that aren't available
 * here. Each is shown as stored, with its amount, and can only be removed.
 * Nothing here can add a trigger.
 */
export function KeptTriggers({ triggers, isRemoved, onRemovedChange, calculations = [], idPrefix }: KeptTriggersProps) {
  const { translate } = useTranslation()
  const names = useTriggerNames(triggers.map((t) => t.type))

  if (triggers.length === 0) return null

  return (
    <div className="space-y-2">
      {triggers.map((trigger) => {
        const name = names[trigger.type] ?? idAsWords(trigger.type)
        const removed = isRemoved(trigger.type)
        const labelId = `${idPrefix}-${trigger.type}-name`
        const calculation = calculations.find((c) => c.id === trigger.calculationType)?.name ?? trigger.calculationType
        const args = Object.entries(trigger.calculationArgs ?? {})

        return (
          <div
            key={trigger.type}
            role="group"
            aria-labelledby={labelId}
            data-testid={`${idPrefix}-${trigger.type}`}
            className="flex items-start justify-between gap-3 rounded-md border border-dashed p-3"
          >
            <div className="grid gap-1 min-w-0">
              <span id={labelId} className={removed ? 'text-sm line-through text-muted-foreground' : 'text-sm'}>
                {name}
              </span>
              {(calculation || args.length > 0) && (
                <span className="text-sm text-muted-foreground break-words">
                  {[calculation, ...args.map(([key, value]) => `${key === 'value' ? translate('amount') : key} ${String(value)}`)]
                    .filter(Boolean)
                    .join(', ')}
                </span>
              )}
              <span className="text-sm text-muted-foreground">
                {removed
                  ? translate('Removed when you save.')
                  : translate("Needs an integration that isn't connected. Kept as is.")}
              </span>
            </div>
            <Button
              type="button"
              variant="outline"
              size="sm"
              className="shrink-0"
              onClick={() => onRemovedChange(trigger.type, !removed)}
              aria-label={removed ? `${translate('Keep')} ${name}` : `${translate('Remove')} ${name}`}
            >
              {removed ? translate('Keep') : translate('Remove')}
            </Button>
          </div>
        )
      })}
    </div>
  )
}
