import type { ReactNode } from 'react'
import { Checkbox } from '@service/components/ui/checkbox'
import { RadioGroupItem } from '@service/components/ui/radio-group'
import { cn } from '@service/components/lib/utils'
import { optionSurface } from './optionSurface'

export interface OptionCardProps {
  /** Id of the checkbox or radio item. Its label points at it, so the card's name is its title. */
  id: string
  /** `checkbox` for a list of independent choices, `radio` inside a `RadioGroup`. */
  kind: 'checkbox' | 'radio'
  /** The plain-language title, such as "They use a coupon code". */
  title: string
  /** The app's technical term as secondary text, such as "Coupon Code Used". */
  technicalTerm?: string
  /** A "?" help tooltip, usually a `HelpTooltip`. */
  help?: ReactNode
  /** A plan tag, such as "Essentials". */
  planTag?: string
  /** For a radio card, the `RadioGroupItem` value. */
  value?: string
  /** For a checkbox card, whether it is checked. */
  checked?: boolean
  /** For a checkbox card, called with the new state. */
  onCheckedChange?: (checked: boolean) => void
  disabled?: boolean
  /** The id of text that explains the option, such as why it is locked. The control's `aria-describedby`. */
  describedBy?: string
  /** Controls shown under the title only while the option is chosen, such as a points input. */
  children?: ReactNode
}

/**
 * A choice drawn as a card: a checkbox or radio item, a plain title, the
 * technical term as secondary text, an optional plan tag and help tooltip,
 * and the option's own controls once it is chosen.
 *
 * It uses the app's `Checkbox` and `RadioGroupItem`, never raw inputs.
 */
export function OptionCard({
  id,
  kind,
  title,
  technicalTerm,
  help,
  planTag,
  value,
  checked,
  onCheckedChange,
  disabled,
  describedBy,
  children,
}: OptionCardProps): ReactNode {
  return (
    <div
      className={cn(
        'rounded-lg border p-3',
        optionSurface(checked === true),
        // The words and control fade, not the tile, so a locked tile stays white inside an amber card.
        disabled && '[&>*]:opacity-60',
      )}
    >
      <div className="flex items-start gap-3">
        {kind === 'checkbox' ? (
          <Checkbox
            id={id}
            className="mt-0.5"
            checked={checked}
            disabled={disabled}
            aria-describedby={describedBy}
            onCheckedChange={(next) => onCheckedChange?.(next === true)}
          />
        ) : (
          <RadioGroupItem id={id} className="mt-0.5" value={value ?? id} disabled={disabled} aria-describedby={describedBy} />
        )}
        <div className="flex-1 space-y-0.5">
          <div className="flex flex-wrap items-center gap-2">
            {/* The help icon follows the title's last word, joined to it, so a narrow card never leaves it on a line alone. */}
            <span className="min-w-0">
              <label htmlFor={id} className="cursor-pointer text-sm font-medium">
                {title}
              </label>
              {help && !planTag && (
                <span className="whitespace-nowrap">
                  {'\u2060'}
                  <span className="ml-1.5 inline-flex align-middle">{help}</span>
                </span>
              )}
            </span>
            {planTag && (
              <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                {planTag}
              </span>
            )}
            {planTag && help}
          </div>
          {technicalTerm && <p className="text-xs text-muted-foreground">{technicalTerm}</p>}
        </div>
      </div>
      {checked && children && <div className="mt-3 pl-7">{children}</div>}
    </div>
  )
}
