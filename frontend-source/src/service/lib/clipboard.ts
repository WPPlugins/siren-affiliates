/**
 * Copy text to the clipboard. The Clipboard API exists only on https and
 * localhost, and a browser can refuse it, so this falls back to selecting a
 * hidden textarea and running the copy command. Rejects when both fail, so
 * callers can tell the person instead of failing silently.
 */
export async function writeClipboard(text: string): Promise<void> {
  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text)
      return
    } catch {
      // Refused, for example without focus or permission. Try the old way.
    }
  }
  if (!copyWithTextarea(text)) {
    throw new Error('Copy failed')
  }
}

function copyWithTextarea(text: string): boolean {
  if (typeof document === 'undefined' || typeof document.execCommand !== 'function') return false
  const textarea = document.createElement('textarea')
  textarea.value = text
  textarea.setAttribute('readonly', '')
  textarea.style.position = 'fixed'
  textarea.style.top = '0'
  textarea.style.left = '0'
  textarea.style.opacity = '0'
  textarea.style.pointerEvents = 'none'
  // A modal dialog traps focus, so the textarea goes next to the active element.
  const host = document.activeElement?.closest('[role="dialog"]') ?? document.body
  const previousFocus = document.activeElement as HTMLElement | null
  host.appendChild(textarea)
  try {
    textarea.focus()
    textarea.select()
    textarea.setSelectionRange(0, text.length)
    return document.execCommand('copy')
  } catch {
    return false
  } finally {
    textarea.remove()
    previousFocus?.focus?.()
  }
}
