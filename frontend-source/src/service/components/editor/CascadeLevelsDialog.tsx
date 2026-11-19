import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
} from '@service/components/ui'
import { AmountInput } from '@service/components/ui/amount-input'
import { toShownAmount, toStoredAmount, type CurrencyDefinition } from '@core/utils/currency'
import { useTranslation } from '@service/i18n'
import { fill } from '@service/i18n/text'
import { MAX_CASCADE_LEVELS } from './cascade'

export interface CascadeLevelsDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** The engagement type or metric being set, such as "Coupon Code Used". */
  eventName: string
  /** The program or distributor name, for the description line. */
  recordName: string
  /** The bound collaborator group's name and structure, such as "Affiliate Chain, a linear chain group". */
  groupDescription: string
  /** The saved levels as calculation args: `pointsAtLayer1` to `pointsAtLayer5`. */
  args: Record<string, unknown>
  /**
   * Called with the new args when the person selects "Done". Every level from
   * 1 to MAX_CASCADE_LEVELS is present as a whole number of 0 or more. Cancel
   * calls nothing and drops the edits.
   */
  onSave: (args: Record<string, number>) => void
  /**
   * The currency the levels pay in, when they are money, as under a bonus on
   * each person's own results. Each level is then typed as an amount, such as
   * 300 for $300.00, and saved in minor units. Without it a level is points.
   */
  currency?: CurrencyDefinition
}

const LEVELS = Array.from({ length: MAX_CASCADE_LEVELS }, (_, index) => index + 1)

/** A whole number of 0 or more, from a saved arg or typed text. Anything else is 0. */
function wholeNumber(value: unknown): number {
  const number = typeof value === 'number' ? value : parseFloat(String(value ?? ''))
  return Number.isFinite(number) && number > 0 ? Math.floor(number) : 0
}

/** The levels as the person reads them: points, or an amount such as 300 for a stored 30000. */
function levelsFrom(args: Record<string, unknown>, currency: CurrencyDefinition | undefined): string[] {
  return LEVELS.map((level) => {
    const stored = wholeNumber(args[`pointsAtLayer${level}`])
    return String(currency ? toShownAmount(stored, currency) : stored)
  })
}

/**
 * "Points by level": one number input per cascade level (`#layer-1` to
 * `#layer-5`, labelled "Level 1" and so on), built on the app's Dialog with
 * an outline Cancel and a primary Done.
 */
export function CascadeLevelsDialog({
  open,
  onOpenChange,
  eventName,
  recordName,
  groupDescription,
  args,
  onSave,
  currency,
}: CascadeLevelsDialogProps): ReactNode {
  const { translate } = useTranslation()
  const [levels, setLevels] = useState<string[]>(() => levelsFrom(args, currency))

  // Each time the dialog opens it starts from the saved levels, so a cancelled edit never lingers.
  useEffect(() => {
    if (open) setLevels(levelsFrom(args, currency))
    // eslint-disable-next-line react-hooks/exhaustive-deps -- Reset on open only, not on every args change while editing.
  }, [open])

  const handleDone = () => {
    const saved: Record<string, number> = {}
    LEVELS.forEach((level, index) => {
      // An amount is held as typed and saved in minor units, which are whole numbers too.
      saved[`pointsAtLayer${level}`] = currency ? wholeNumber(toStoredAmount(parseFloat(levels[index]) || 0, currency)) : wholeNumber(levels[index])
    })
    onSave(saved)
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{currency ? translate('Amount by level') : translate('Points by level')}</DialogTitle>
          <DialogDescription>
            {fill(currency ? translate('Set the amount each level above the collaborator earns for {event} in {record}. {group}.') : translate('Set the points each level above the collaborator earns for {event} in {record}. {group}.'), {
              event: eventName,
              record: recordName,
              group: groupDescription,
            })}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          {LEVELS.map((level, index) => (
            <div key={level} className="grid gap-1.5">
              <Label htmlFor={`layer-${level}`}>{fill(translate('Level {level}'), { level })}</Label>
              {currency ? (
                <AmountInput
                  id={`layer-${level}`}
                  min={0}
                  definition={currency}
                  value={toStoredAmount(parseFloat(levels[index]) || 0, currency)}
                  onChange={(stored) => {
                    const next = String(toShownAmount(stored, currency))
                    setLevels((current) => current.map((value, at) => (at === index ? next : value)))
                  }}
                />
              ) : (
                <Input
                  id={`layer-${level}`}
                  type="number"
                  min={0}
                  step={1}
                  inputMode="numeric"
                  value={levels[index]}
                  onChange={(event) => {
                    const next = event.target.value
                    setLevels((current) => current.map((value, at) => (at === index ? next : value)))
                  }}
                />
              )}
            </div>
          ))}
        </div>
        <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            {translate('Cancel')}
          </Button>
          <Button onClick={handleDone}>{translate('Done')}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
