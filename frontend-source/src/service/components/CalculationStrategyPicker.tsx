import { useEffect } from 'react'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { CurrencyDefinition } from '@core/utils/currency'
import { AmountInput } from '@service/components/ui/amount-input'
import {
  Input,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import type { HelpTopic } from '@service/components/help/help-content'

/**
 * How one arg is typed when it is not a plain number. Each kind carries the
 * label a person reads, already translated.
 *
 * - `percent`: a number from 0 to 100, decimals allowed, with a % sign.
 * - `money`: an amount in a currency. The arg holds the stored amount, such
 *   as cents, and the field shows and takes what a person reads, such as
 *   dollars.
 *
 * Either can carry a `prompt`, which asks for a missing answer in amber
 * under its field, in place of the calculation's description.
 */
export type CalculationArgInput =
  | { kind: 'percent'; label: string; prompt?: string }
  | { kind: 'money'; label: string; definition: CurrencyDefinition | undefined; prompt?: string }

interface CalculationStrategyPickerProps {
  /** All registered calc strategies (from the registry store). */
  options: CalculationStrategyOption[]
  /** Currently-selected calc strategy id. */
  value: string
  /** Currently-set args for the selected strategy. */
  args: Record<string, unknown>
  /** Fires when the user picks a different strategy. */
  onChangeStrategy: (id: string) => void
  /** Fires when the user edits an arg input. */
  onChangeArg: (key: string, value: unknown) => void
  /** Optional id prefix for accessibility labelling. */
  idPrefix?: string
  /** Optional inline label rendered above the picker. */
  label?: string
  /** Optional help topic rendered as a tooltip next to the label. */
  helpTopic?: HelpTopic
  /**
   * Optional map of arg-key → help topic. Each matching arg input renders
   * a tooltip next to its label. Lets the parent screen explain
   * calc-specific args (e.g. `value` → `engagement-points`) without
   * coupling the picker to any particular strategy.
   */
  helpTopicByArg?: Record<string, HelpTopic>
  /** Routes the tooltip's "Learn more" click upward when set. */
  onHelpLearnMore?: (topic: HelpTopic) => void
  /** Disables every input. */
  disabled?: boolean
  /** Args typed as a percent or an amount of money, keyed by arg. The rest are plain numbers. */
  argInputs?: Record<string, CalculationArgInput>
  /** A refusal of the chosen calculation, shown under the select. */
  error?: string
  /** A refusal of an arg, by arg key, shown under its input. */
  argErrors?: Record<string, string>
}

/**
 * Title-cases a raw arg key for display ("value" → "Value", "maxPoints" →
 * "Max Points"). Backend currently returns only the key; once it grows a
 * per-arg display-name field this becomes a passthrough.
 */
function formatArgLabel(key: string): string {
  return key
    .replace(/([A-Z])/g, ' $1')
    .replace(/^./, (c) => c.toUpperCase())
    .trim()
}

/**
 * Generic picker that surfaces the registered calculation-strategy
 * options for a program × engagement type or distributor × metric type
 * row. The selected strategy's `requiredArgs` drive which args inputs
 * render — each required key gets a labeled number input. This keeps
 * future calc strategies (cascade, telescoping, etc.) free of frontend
 * changes: as long as they declare their args via the registry
 * endpoint, the picker renders them.
 *
 * Args are tracked as a generic record on the parent; this component
 * doesn't impose a shape beyond "key → primitive value." For the
 * default `fixed` calc, that's `{ value: 100 }`.
 */
export function CalculationStrategyPicker({
  options,
  value,
  args,
  onChangeStrategy,
  onChangeArg,
  idPrefix = 'calc-strategy',
  label,
  helpTopic,
  helpTopicByArg,
  onHelpLearnMore,
  disabled = false,
  argInputs,
  error,
  argErrors,
}: CalculationStrategyPickerProps) {
  const selected = options.find((o) => o.id === value)
  /** The props that tie a refused field to its message, so a screen reader reads it with the field. */
  const invalid = (id: string, message: string | undefined, prompt?: string) =>
    message ? { 'aria-invalid': true as const, 'aria-describedby': `${id}-error` } : prompt ? { 'aria-describedby': `${id}-prompt` } : {}
  const errorText = (id: string, message: string | undefined) =>
    message ? (
      <p id={`${id}-error`} role="alert" className="text-sm text-red-700 dark:text-red-400">
        {message}
      </p>
    ) : null

  // Default to the first option if nothing is selected yet (fresh row).
  useEffect(() => {
    if (!value && options.length > 0) {
      onChangeStrategy(options[0].id)
    }
  }, [value, options, onChangeStrategy])

  if (options.length === 0) {
    return null
  }

  return (
    <div className="space-y-3">
      <div className="space-y-1.5">
        {label && (
          <Label htmlFor={`${idPrefix}-select`} className="text-sm font-medium flex items-center">
            {label}
            {helpTopic && (
              <HelpTooltip topic={helpTopic} side="right" onLearnMore={onHelpLearnMore} />
            )}
          </Label>
        )}
        <Select value={value} onValueChange={onChangeStrategy} disabled={disabled}>
          <SelectTrigger id={`${idPrefix}-select`} className="w-full max-w-xs" {...invalid(`${idPrefix}-select`, error)}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {options.map((opt) => (
              <SelectItem key={opt.id} value={opt.id}>
                {opt.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {selected?.description && !Object.values(argInputs ?? {}).some((input) => input.prompt) && (
          <p className="text-xs text-muted-foreground">{selected.description}</p>
        )}
        {errorText(`${idPrefix}-select`, error)}
      </div>
      {selected && selected.requiredArgs.length > 0 && (
        <div className="grid gap-3 sm:grid-cols-2">
          {selected.requiredArgs.map((argKey) => {
            const argTopic = helpTopicByArg?.[argKey]
            const input = argInputs?.[argKey]
            const inputId = `${idPrefix}-arg-${argKey}`
            if (input) {
              return (
                <div key={argKey} className="space-y-1.5">
                  <Label htmlFor={inputId} className="text-sm font-medium flex items-center">
                    {input.label}
                  </Label>
                  {input.kind === 'money' ? (
                    <AmountInput
                      id={inputId}
                      value={typeof args[argKey] === 'number' ? (args[argKey] as number) : undefined}
                      onChange={(stored) => onChangeArg(argKey, stored)}
                      definition={input.definition}
                      disabled={disabled}
                      {...invalid(inputId, argErrors?.[argKey], input.prompt)}
                    />
                  ) : (
                    <div className="flex items-center gap-2">
                      <Input
                        id={inputId}
                        type="number"
                        min="0"
                        max="100"
                        step="any"
                        value={(args[argKey] as number | string | undefined) ?? ''}
                        onChange={(e) => onChangeArg(argKey, e.target.value === '' ? '' : Number(e.target.value))}
                        disabled={disabled}
                        {...invalid(inputId, argErrors?.[argKey], input.prompt)}
                      />
                      <span className="text-muted-foreground">%</span>
                    </div>
                  )}
                  {input.prompt && !argErrors?.[argKey] && (
                    <p id={`${inputId}-prompt`} className="text-sm text-amber-700 dark:text-amber-300">
                      {input.prompt}
                    </p>
                  )}
                  {errorText(inputId, argErrors?.[argKey])}
                </div>
              )
            }
            return (
              <div key={argKey} className="space-y-1.5">
                <Label
                  htmlFor={inputId}
                  className="text-sm font-medium flex items-center"
                >
                  {formatArgLabel(argKey)}
                  {argTopic && (
                    <HelpTooltip topic={argTopic} side="right" onLearnMore={onHelpLearnMore} />
                  )}
                </Label>
                <Input
                  id={inputId}
                  type="number"
                  value={(args[argKey] as number | string | undefined) ?? ''}
                  onChange={(e) =>
                    onChangeArg(argKey, e.target.value === '' ? '' : Number(e.target.value))
                  }
                  disabled={disabled}
                  {...invalid(inputId, argErrors?.[argKey])}
                />
                {errorText(inputId, argErrors?.[argKey])}
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
