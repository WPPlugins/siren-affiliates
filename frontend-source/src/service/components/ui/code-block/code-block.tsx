import { useEffect, useMemo, useState } from 'react'
import type { CSSProperties } from 'react'
import { cn } from '../../lib/utils'
import { CopyButton } from '../copy-button'
import { highlightCode } from './highlight'
import type { CodeLanguage, HighlightedToken } from './highlight'

export type { CodeLanguage } from './highlight'

export interface CodeBlockTab {
  /** Tab label, such as "npm" or "PHP". */
  label: string
  code: string
  language?: CodeLanguage
}

export interface CodeBlockProps {
  /** The code to show. Not needed when tabs carry it. */
  code?: string
  language?: CodeLanguage
  /** A file name or caption shown in the header. */
  title?: string
  /** Visible text on the copy button. The button is icon-only without it. */
  copyLabel?: string
  /** Accessible name for an icon-only copy button. */
  copyAriaLabel?: string
  /** Set false when the surrounding screen already has its own copy control. */
  copy?: boolean
  testId?: string
  /** Wrap long lines instead of scrolling sideways. */
  wrap?: boolean
  /** Height the block grows to before it scrolls. */
  maxHeight?: 'sm' | 'md' | 'lg' | 'none'
  /** Language tabs or package manager tabs. Replaces code and language. */
  tabs?: CodeBlockTab[]
  className?: string
}

const LANGUAGE_NAMES: Record<CodeLanguage, string> = {
  bash: 'Shell',
  javascript: 'JavaScript',
  typescript: 'TypeScript',
  python: 'Python',
  php: 'PHP',
  json: 'JSON',
  html: 'HTML',
  text: '',
}

const MAX_HEIGHT: Record<NonNullable<CodeBlockProps['maxHeight']>, string> = {
  sm: 'max-h-48',
  md: 'max-h-72',
  lg: 'max-h-96',
  none: '',
}

function useHighlight(code: string, language: CodeLanguage) {
  const [result, setResult] = useState<{ key: string; lines: HighlightedToken[][] } | null>(null)
  const key = `${language}\u0000${code}`

  useEffect(() => {
    let cancelled = false
    highlightCode(code, language)
      .then((lines) => {
        if (!cancelled && lines) setResult({ key, lines })
      })
      .catch(() => {
        // Colour is a nicety. The plain text stays.
      })
    return () => {
      cancelled = true
    }
  }, [code, language, key])

  return result && result.key === key ? result.lines : null
}

function tokenStyle(token: HighlightedToken): CSSProperties {
  return {
    '--code-light': token.light,
    '--code-dark': token.dark,
    fontStyle: token.italic ? 'italic' : undefined,
  } as CSSProperties
}

/**
 * Code with Siren's syntax colours, an optional file name or tabs, and a copy
 * button. Highlighting loads on first use and falls back to plain text, so the
 * code is always readable. Long lines scroll inside the block.
 */
export function CodeBlock({
  code = '',
  language = 'text',
  title,
  copyLabel,
  copyAriaLabel,
  copy = true,
  testId,
  wrap = false,
  maxHeight = 'md',
  tabs,
  className,
}: CodeBlockProps) {
  const [activeIndex, setActiveIndex] = useState(0)
  const activeTab = tabs?.length ? tabs[Math.min(activeIndex, tabs.length - 1)] : undefined
  const activeCode = activeTab ? activeTab.code : code
  const activeLanguage = activeTab ? (activeTab.language ?? language) : language
  const lines = useHighlight(activeCode, activeLanguage)
  const tabId = useMemo(() => `code-tabs-${Math.random().toString(36).slice(2, 8)}`, [])

  const caption = title ?? (tabs?.length ? '' : LANGUAGE_NAMES[activeLanguage])
  const hasHeader = Boolean(tabs?.length) || Boolean(caption) || copy

  return (
    <div
      className={cn(
        'min-w-0 max-w-full overflow-hidden rounded-lg border border-border/60 bg-muted dark:bg-background',
        className,
      )}
    >
      {hasHeader && (
        <div
          className={cn(
            'flex items-center justify-between gap-2 border-b border-border/60 bg-card/50 pr-1.5',
            tabs?.length ? 'pl-0' : 'pl-3',
          )}
        >
          {tabs?.length ? (
            <div role="tablist" className="flex min-w-0 overflow-x-auto">
              {tabs.map((tab, index) => {
                const selected = index === activeIndex
                return (
                  <button
                    key={tab.label}
                    type="button"
                    role="tab"
                    id={`${tabId}-tab-${index}`}
                    aria-selected={selected}
                    aria-controls={`${tabId}-panel`}
                    onClick={() => setActiveIndex(index)}
                    className={cn(
                      'border-b-2 px-3.5 py-2 text-xs transition-colors',
                      selected
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                  >
                    {tab.label}
                  </button>
                )
              })}
            </div>
          ) : (
            <span className="min-w-0 truncate py-2 font-mono text-xs text-muted-foreground">{caption}</span>
          )}
          {copy && (
            <div className="shrink-0 py-1">
              <CopyButton value={activeCode} label={copyLabel} ariaLabel={copyAriaLabel} />
            </div>
          )}
        </div>
      )}
      <pre
        data-testid={testId}
        role={tabs?.length ? 'tabpanel' : undefined}
        id={tabs?.length ? `${tabId}-panel` : undefined}
        aria-labelledby={tabs?.length ? `${tabId}-tab-${activeIndex}` : undefined}
        className={cn(
          'm-0 overflow-auto p-3 font-mono text-xs leading-relaxed text-foreground',
          wrap ? 'whitespace-pre-wrap break-words' : 'whitespace-pre',
          MAX_HEIGHT[maxHeight],
        )}
      >
        <code>
          {lines
            ? lines.map((line, lineIndex) => (
                <span key={lineIndex}>
                  {line.map((token, tokenIndex) => (
                    <span key={tokenIndex} className="code-token" style={tokenStyle(token)}>
                      {token.content}
                    </span>
                  ))}
                  {lineIndex < lines.length - 1 ? '\n' : null}
                </span>
              ))
            : activeCode}
        </code>
      </pre>
    </div>
  )
}
