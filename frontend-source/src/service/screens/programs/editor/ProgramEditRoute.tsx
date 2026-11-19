import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { Navigate, useParams } from 'react-router-dom'
import { api } from '@service/api/client'
import { Button, LoadingSpinner } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { ProgramsEditScreen } from '../ProgramsEditScreen'

/**
 * The route for `/programs/:id`. A draft is still being set up, so its edit
 * address goes to `/programs/:id/setup` and the person never sees the edit
 * cards for it. Any other program opens the edit screen. If the status can't
 * be read, the route can't tell which screen the program needs, so it logs the
 * error and offers to try again.
 */
export function ProgramEditRoute(): ReactNode {
  const { id } = useParams<{ id: string }>()
  const { translate } = useTranslation()
  const [checked, setChecked] = useState<{ id: string | undefined; draft: boolean | null } | null>(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    if (!id) return

    let cancelled = false
    api
      .get<{ status?: string }>(`/programs/${id}`, { fields: 'id,status' })
      .then((program) => !cancelled && setChecked({ id, draft: program.status === 'draft' }))
      .catch((error: unknown) => {
        if (cancelled) return
        console.error('[Siren] A program\'s status could not be read.', error)
        setChecked({ id, draft: null })
      })

    return () => {
      cancelled = true
    }
  }, [id, attempt])

  const retry = () => {
    setChecked(null)
    setAttempt((count) => count + 1)
  }

  if (!id) return <ProgramsEditScreen />
  if (checked?.id !== id) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (checked.draft === null) {
    return (
      <div role="alert" className="mx-auto max-w-md space-y-4 py-12 text-center">
        <p className="text-sm text-muted-foreground">{translate("Siren couldn't open this program. Try again in a moment.")}</p>
        <Button onClick={retry}>{translate('Try again')}</Button>
      </div>
    )
  }

  return checked.draft ? <Navigate to={`/programs/${id}/setup`} replace /> : <ProgramsEditScreen />
}
