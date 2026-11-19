import { useEffect, useRef, useState } from 'react'
import { Check, Copy, X } from 'lucide-react'
import { useTranslation } from '@service/i18n'
import { writeClipboard } from '@service/lib/clipboard'
import { Button } from './button'

type CopyState = 'idle' | 'copied' | 'failed'

/**
 * Copies a value to the clipboard and confirms it for two seconds. Works on
 * plain http too, and says so when the browser blocks the copy.
 */
export function CopyButton({ value, label, ariaLabel, disabled }: { value: string; label?: string; ariaLabel?: string; disabled?: boolean }) {
  const { translate } = useTranslation()
  const [state, setState] = useState<CopyState>('idle')
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(
    () => () => {
      if (timer.current) clearTimeout(timer.current)
    },
    [],
  )

  const show = (next: CopyState) => {
    setState(next)
    if (timer.current) clearTimeout(timer.current)
    timer.current = setTimeout(() => setState('idle'), next === 'failed' ? 4000 : 2000)
  }

  const handleCopy = async () => {
    try {
      await writeClipboard(value)
      show('copied')
    } catch {
      show('failed')
    }
  }

  const failedText = translate('Copy failed. Select the text and copy it.')
  const icon =
    state === 'copied' ? (
      <Check className="h-4 w-4" />
    ) : state === 'failed' ? (
      <X className="h-4 w-4 text-destructive" />
    ) : (
      <Copy className="h-4 w-4" />
    )

  return (
    <>
      <Button
        variant="outline"
        size="sm"
        onClick={handleCopy}
        disabled={disabled}
        aria-label={state === 'failed' ? failedText : (ariaLabel ?? label ?? translate('Copy'))}
        title={state === 'failed' ? failedText : undefined}
      >
        {icon}
        {label && (
          <span>{state === 'copied' ? translate('Copied') : state === 'failed' ? translate('Copy failed') : label}</span>
        )}
      </Button>
      <span className="sr-only" role="status" aria-live="polite">
        {state === 'copied' && !label ? translate('Copied') : state === 'failed' ? failedText : ''}
      </span>
    </>
  )
}
