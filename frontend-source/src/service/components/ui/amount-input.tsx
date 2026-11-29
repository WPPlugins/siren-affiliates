import * as React from 'react'
import { Input } from '@service/components/ui/input'
import { cn } from '@service/components/lib/utils'
import {
  amountInputStep,
  currencyDecimalPlaces,
  toShownAmount,
  toStoredAmount,
} from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'

export interface AmountInputProps
  extends Omit<React.ComponentProps<typeof Input>, 'value' | 'onChange' | 'type' | 'step'> {
  /** The stored amount, as the API holds it. Undefined shows an empty field. */
  value: number | null | undefined
  /** Called with the stored amount for what the person typed. */
  onChange: (stored: number) => void
  /**
   * Called in place of `onChange` when the person empties the field, for a
   * caller whose amount may be left unset. Without it an empty field hands
   * back 0, as before.
   */
  onClear?: () => void
  /**
   * The currency the amount is in, from the currency registry. It decides
   * the symbol, where the symbol sits, how many decimals may be typed, and
   * how the typed number becomes a stored amount. Without it the field is
   * disabled, because nothing here guesses a currency's rules.
   */
  definition: CurrencyDefinition | undefined
}

/**
 * A number field for an amount in a given currency.
 *
 * The person types what they read: 5 for five dollars, 5 for five points.
 * The field hands back the stored amount for that currency: 500 and 5.
 */
export const AmountInput = React.forwardRef<HTMLInputElement, AmountInputProps>(
  ({ value, onChange, onClear, definition, className, disabled, ...props }, ref) => {
    const symbol = definition?.symbol?.trim() || definition?.code || ''
    const after = definition?.symbolPosition === 'after'
    const places = currencyDecimalPlaces(definition)

    const shown =
      value === null || value === undefined || !definition ? '' : toShownAmount(value, definition)

    return (
      <div className="relative">
        {symbol && (
          <span
            data-testid="amount-input-symbol"
            data-position={after ? 'after' : 'before'}
            className={cn(
              'absolute top-1/2 -translate-y-1/2 text-muted-foreground text-sm pointer-events-none select-none',
              after ? 'right-8' : 'left-2.5'
            )}
          >
            {symbol}
          </span>
        )}
        <Input
          ref={ref}
          type="number"
          inputMode={places === 0 ? 'numeric' : 'decimal'}
          step={amountInputStep(definition)}
          value={shown}
          disabled={disabled || !definition}
          onChange={(event) =>
            onClear && event.target.value.trim() === ''
              ? onClear()
              : onChange(toStoredAmount(parseFloat(event.target.value) || 0, definition))
          }
          className={className}
          style={after ? undefined : { paddingLeft: `${Math.max(1.1, 0.55 + symbol.length * 0.6)}rem` }}
          {...props}
        />
      </div>
    )
  }
)
AmountInput.displayName = 'AmountInput'
