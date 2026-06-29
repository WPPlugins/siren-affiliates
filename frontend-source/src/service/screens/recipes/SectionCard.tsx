import { useState } from 'react'
import { ChevronDown, ChevronRight } from 'lucide-react'
import type { PreviewSection, PreviewSectionCategory } from '@service/api/recipes'
import { useTranslation } from '@service/i18n'

const categoryStyles: Record<PreviewSectionCategory, { label: string; className: string }> = {
  ready: {
    label: 'Ready',
    className: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
  },
  'requires-feature': {
    label: 'Needs feature',
    className: 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
  },
  'will-skip': {
    label: 'Will skip',
    className: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
  },
  unknown: {
    label: 'Unknown',
    className: 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300',
  },
}

/**
 * Renders a single stanza summary from the preview payload.
 *
 * Shows the total count, category chip, and a capped sample of entries so the
 * UI is bounded even when the recipe contains tens of thousands of rows.
 */
export function SectionCard({ section }: { section: PreviewSection }) {
  const { translate, translatePlural } = useTranslation()
  const [isOpen, setIsOpen] = useState(true)

  const category = categoryStyles[section.category] ?? categoryStyles.ready

  const countLabel = translatePlural('item', 'items', section.count)
  const hasMore = section.count > section.samples.length

  return (
    <section className="rounded-lg border bg-card">
      <header className="flex items-center justify-between gap-4 px-4 py-3">
        <button
          type="button"
          onClick={() => setIsOpen((prev) => !prev)}
          className="flex items-center gap-2 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-md"
          aria-expanded={isOpen}
        >
          {isOpen ? (
            <ChevronDown className="h-4 w-4 text-muted-foreground" />
          ) : (
            <ChevronRight className="h-4 w-4 text-muted-foreground" />
          )}
          <h3 className="text-sm font-semibold">{section.label}</h3>
          <span className="text-sm text-muted-foreground">
            {section.count.toLocaleString()} {countLabel}
          </span>
        </button>

        <span
          className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${category.className}`}
        >
          {translate(category.label)}
        </span>
      </header>

      {isOpen && section.samples.length > 0 && (
        <div className="border-t">
          <ul className="divide-y">
            {section.samples.map((sample) => (
              <li key={sample.key} className="px-4 py-2 text-sm">
                <div className="font-medium">{sample.name || sample.key}</div>
                {sample.meta.length > 0 && (
                  <div className="text-xs text-muted-foreground">
                    {sample.meta.join(' · ')}
                  </div>
                )}
              </li>
            ))}
          </ul>
          {hasMore && (
            <div className="border-t px-4 py-2 text-xs text-muted-foreground">
              {translate(
                `+ ${(section.count - section.samples.length).toLocaleString()} more not shown.`
              )}
            </div>
          )}
        </div>
      )}
    </section>
  )
}
