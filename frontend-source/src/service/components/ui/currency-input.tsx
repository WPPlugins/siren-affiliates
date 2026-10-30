import * as React from 'react'
import { cn } from '@service/components/lib/utils'
import { currencyDecimalPlaces, formatWithDefinition, toStoredAmount } from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'

export interface CurrencyInputProps
  extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'> {
  /**
   * The amount as a person reads it (e.g., 10.50 for $10.50, 5 for 5 points)
   */
  value: number
  /**
   * Called with the new amount, in the same units
   */
  onChange: (value: number) => void
  /**
   * The currency the amount is in, from the currency registry. It decides
   * how many decimals the field edits and how the amount is drawn. Without
   * it the field is disabled, because nothing here guesses a currency's rules.
   */
  definition: CurrencyDefinition | undefined
}

/**
 * Currency input with ATM-style entry.
 *
 * - Typing shifts digits from right. With two decimal places: 1 → 0.01,
 *   12 → 0.12, 123 → 1.23. With none, as for points: 1 → 1, 12 → 12.
 * - Backspace removes rightmost digit
 * - Decimal point support: typing "." allows direct decimal entry, when the
 *   currency has decimal places
 * - Clear with Escape or when value is 0 and backspace pressed
 *
 * The value prop and onChange callback use the amount a person reads, never
 * the stored integer. The currency's definition supplies every rule.
 */
const CurrencyInput = React.forwardRef<HTMLInputElement, CurrencyInputProps>(
  ({ className, value, onChange, definition, disabled, ...props }, ref) => {
    const [displayValue, setDisplayValue] = React.useState('')
    const [isDirectEntry, setIsDirectEntry] = React.useState(false)
    const inputRef = React.useRef<HTMLInputElement>(null)

    // Combine refs
    React.useImperativeHandle(ref, () => inputRef.current!)

    const places = currencyDecimalPlaces(definition)
    // The smallest step the field edits: 100 per unit for dollars, 1 for points.
    const unit = 10 ** places

    // Format value for display
    const formatForDisplay = React.useCallback((val: number, currency: CurrencyDefinition | undefined) => {
      if (!currency) return ''

      return formatWithDefinition(toStoredAmount(val || 0, currency), currency)
    }, [])

    // Update display when value changes externally
    React.useEffect(() => {
      if (!isDirectEntry) {
        setDisplayValue(formatForDisplay(value, definition))
      }
    }, [value, definition, formatForDisplay, isDirectEntry])

    const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
      // Allow navigation keys
      if (['Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) {
        return
      }

      // Escape clears
      if (e.key === 'Escape') {
        e.preventDefault()
        setIsDirectEntry(false)
        onChange(0)
        return
      }

      // Handle decimal point - switch to direct entry mode
      if (e.key === '.') {
        e.preventDefault()
        // A currency counted in whole units has no decimals to enter.
        if (places === 0) return
        setIsDirectEntry(true)
        const currentWhole = Math.floor(value)
        setDisplayValue(`${currentWhole}.`)
        return
      }

      // Handle backspace
      if (e.key === 'Backspace') {
        e.preventDefault()

        if (isDirectEntry) {
          // In direct entry mode, act like normal text input
          const newDisplay = displayValue.slice(0, -1)
          if (!/[0-9]/.test(newDisplay)) {
            setIsDirectEntry(false)
            onChange(0)
          } else {
            setDisplayValue(newDisplay)
            const parsed = parseFloat(newDisplay.replace(/[^0-9.-]/g, ''))
            if (!isNaN(parsed)) {
              onChange(parsed)
            }
          }
        } else {
          // ATM mode - remove rightmost digit
          const steps = Math.round(value * unit)
          onChange(Math.floor(steps / 10) / unit)
        }
        return
      }

      // Handle digit entry
      if (/^[0-9]$/.test(e.key)) {
        e.preventDefault()

        if (isDirectEntry) {
          // Direct entry mode - append digit
          const newDisplay = displayValue + e.key
          setDisplayValue(newDisplay)
          const parsed = parseFloat(newDisplay.replace(/[^0-9.-]/g, ''))
          if (!isNaN(parsed)) {
            onChange(parsed)
          }
        } else {
          // ATM mode - shift digits left and add new digit on right
          const steps = Math.round(value * unit) * 10 + parseInt(e.key, 10)
          // Cap at a reasonable maximum (999,999.99 for a two-decimal currency)
          if (steps <= 999999 * unit + (unit - 1)) {
            onChange(steps / unit)
          }
        }
        return
      }

      // Prevent all other keys
      e.preventDefault()
    }

    const handleFocus = () => {
      setIsDirectEntry(false)
      // Select all on focus for easy replacement
      setTimeout(() => {
        inputRef.current?.select()
      }, 0)
    }

    const handleBlur = () => {
      setIsDirectEntry(false)
      setDisplayValue(formatForDisplay(value, definition))
    }

    // Handle paste - try to parse as a number
    const handlePaste = (e: React.ClipboardEvent<HTMLInputElement>) => {
      e.preventDefault()
      const text = e.clipboardData.getData('text')
      const parsed = parseFloat(text.replace(/[^0-9.-]/g, ''))
      if (!isNaN(parsed) && parsed >= 0) {
        onChange(parsed)
      }
    }

    return (
      <input
        type="text"
        inputMode={places === 0 ? 'numeric' : 'decimal'}
        disabled={disabled || !definition}
        ref={inputRef}
        className={cn(
          'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors file:border-0 file:bg-transparent file:text-sm file:font-medium placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 text-right',
          className
        )}
        value={displayValue}
        onKeyDown={handleKeyDown}
        onFocus={handleFocus}
        onBlur={handleBlur}
        onPaste={handlePaste}
        onChange={() => {}} // Controlled by keyDown
        {...props}
      />
    )
  }
)
CurrencyInput.displayName = 'CurrencyInput'

export { CurrencyInput }
