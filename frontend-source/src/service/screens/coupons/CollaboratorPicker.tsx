import { useEffect, useState } from 'react'
import { Button, Input, Label } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { collaboratorsApi } from '@service/api/collaborators'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'

/** How many collaborators a search shows at once. */
const SEARCH_RESULTS = 8

export interface PickedCollaborator {
  id: number
  name: string
  email: string | null
  status: string | null
}

/**
 * Finds and picks one collaborator by name or email. Shows the pick with a
 * "Change" button once made.
 */
export function CollaboratorPicker({
  value,
  onChange,
  label,
  id = 'coupon-holder-search',
}: {
  value: PickedCollaborator | null
  onChange: (collaborator: PickedCollaborator | null) => void
  label?: string
  id?: string
}) {
  const { translate } = useTranslation()
  const [query, setQuery] = useState('')
  const [results, setResults] = useState<PickedCollaborator[]>([])
  // True until the first search answers, so the list never says "none found" before it has looked.
  const [searching, setSearching] = useState(true)

  useEffect(() => {
    if (value) return

    let cancelled = false
    const timer = window.setTimeout(() => {
      collaboratorsApi
        // Collaborators only: not the trash, and not anyone only invited.
        .list({ search: query.trim() || undefined, number: SEARCH_RESULTS, status: 'active,pending,inactive,rejected', fields: ['id', 'fullName', 'nickname', 'email', 'status'] })
        .then((list) => {
          if (cancelled) return
          setResults(
            (list.items ?? []).map((collaborator) => ({
              id: Number(collaborator.id),
              name: collaboratorDisplayName(collaborator),
              email: collaborator.email ?? null,
              status: collaborator.status ?? null,
            }))
          )
        })
        .catch(() => {
          if (!cancelled) setResults([])
        })
        .finally(() => {
          if (!cancelled) setSearching(false)
        })
    }, 250)

    return () => {
      cancelled = true
      window.clearTimeout(timer)
    }
  }, [query, value])

  return (
    <div className="space-y-2">
      <Label htmlFor={value ? undefined : id}>{label ?? translate('Collaborator')}</Label>
      {value ? (
        <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2">
          <div className="min-w-0">
            <div className="truncate font-medium">{value.name}</div>
            {value.email && <div className="truncate text-xs text-muted-foreground">{value.email}</div>}
          </div>
          <Button size="sm" variant="ghost" onClick={() => onChange(null)}>
            {translate('Change')}
          </Button>
        </div>
      ) : (
        <>
          <Input
            id={id}
            aria-label={translate('Find a collaborator')}
            value={query}
            onChange={(e) => {
              setSearching(true)
              setQuery(e.target.value)
            }}
            placeholder={translate('Search collaborators by name or email')}
          />
          <ul className="max-h-56 divide-y overflow-y-auto rounded-md border" aria-label={translate('Collaborators')} aria-busy={searching}>
            {results.length === 0 ? (
              <li className="px-3 py-2 text-sm text-muted-foreground">
                {searching ? translate('Searching…') : translate('No collaborators found.')}
              </li>
            ) : (
              results.map((candidate) => (
                <li key={candidate.id}>
                  <button
                    type="button"
                    onClick={() => onChange(candidate)}
                    className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted"
                  >
                    <span className="min-w-0">
                      <span className="block truncate font-medium">{candidate.name}</span>
                      {candidate.email && <span className="block truncate text-xs text-muted-foreground">{candidate.email}</span>}
                    </span>
                    <span className="shrink-0 text-xs text-muted-foreground">
                      {candidate.status && candidate.status !== 'active'
                        ? translate(candidate.status.charAt(0).toUpperCase() + candidate.status.slice(1))
                        : translate('Choose')}
                    </span>
                  </button>
                </li>
              ))
            )}
          </ul>
        </>
      )}
    </div>
  )
}
