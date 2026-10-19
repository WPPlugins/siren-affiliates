import * as React from 'react'
import { cn } from '@service/components/lib/utils'
import { isIsoCurrency } from '@core/utils/currency'

export interface CurrencyInputProps
  extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'> {
  /**
   * Value in dollars (e.g., 10.50 for $10.50)
   */
  value: number
  /**
   * Called with the new dollar value
   */
  onChange: (value: number) => void
  /**
   * Currency code for formatting (default: USD)
   */
  currency?: string
}

/**
 * Currency input with ATM-style entry.
 *
 * - Typing shifts digits from right (1 → 0.01, 12 → 0.12, 123 → 1.23)
 * - Backspace removes rightmost digit
 * - Decimal point support: typing "." allows direct decimal entry
 * - Clear with Escape or when value is 0 and backspace pressed
 *
 * The value prop and onChange callback use dollars (not cents).
 */
const CurrencyInput = React.forwardRef<HTMLInputElement, CurrencyInputProps>(
  ({ className, value, onChange, currency = 'USD', ...props }, ref) => {
    const [displayValue, setDisplayValue] = React.useState('')
    const [isDirectEntry, setIsDirectEntry] = React.useState(false)
    const inputRef = React.useRef<HTMLInputElement>(null)

    // Combine refs
    React.useImperativeHandle(ref, () => inputRef.current!)

    // Format value for display
    const formatForDisplay = React.useCallback((val: number, currency: string) => {
      // The field always edits two decimal places. A code Intl does not know,
      // such as an org's own currency, is shown beside the plain number.
      if (!isIsoCurrency(currency)) {
        return `${Number(val || 0).toFixed(2)} ${currency}`
      }

      try {
        return new Intl.NumberFormat('en-US', {
          style: 'currency',
          currency,
          minimumFractionDigits: 2,
          maximumFractionDigits: 2,
        }).format(val)
      } catch {
        return `${Number(val || 0).toFixed(2)} ${currency}`
      }
    }, [])

    // Update display when value changes externally
    React.useEffect(() => {
      if (!isDirectEntry) {
        setDisplayValue(formatForDisplay(value, currency))
      }
    }, [value, currency, formatForDisplay, isDirectEntry])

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
          if (!newDisplay || newDisplay === '$' || newDisplay === '-$') {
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
          const cents = Math.round(value * 100)
          const newCents = Math.floor(cents / 10)
          onChange(newCents / 100)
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
          const cents = Math.round(value * 100)
          const newCents = cents * 10 + parseInt(e.key, 10)
          // Cap at reasonable maximum (999,999.99)
          if (newCents <= 99999999) {
            onChange(newCents / 100)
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
      setDisplayValue(formatForDisplay(value, currency))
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
        inputMode="decimal"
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
