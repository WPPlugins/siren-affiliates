import { useEffect, useState } from 'react'
import { Link } from '@service/components/Link'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
  LoadingSpinner,
  RadioGroup,
  RadioGroupItem,
} from '@service/components/ui'
import { StagedMembershipManager, type UseStagedMembershipApi } from '@service/components/staged-membership'
import type { ColumnDef } from '@service/components/data-table'
import { programPropertiesApi, type Property } from '@service/api/properties'
import { usePropertyList } from '@service/components/properties/usePropertyList'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'

import type { ProgramPropertiesDraft, ProgramReach } from './useProgramPropertiesDraft'

/** Rows on one page of the property picker. */
const PICKER_PER_PAGE = 10

/**
 * Where a program runs, on its edit screen: Runs on every property, or the
 * Properties chosen for it, in the same staged list the program's
 * collaborators use. Nothing is saved until the form's Update button.
 *
 * Taking the last Property off would make the program run on every Property,
 * so that asks first.
 */
export function ProgramPropertiesCard({ draft }: { draft: ProgramPropertiesDraft }) {
  const { translate } = useTranslation()
  const { properties, saved, error, reach, setReach, staged, finalIds } = draft
  const [pickerSearch, setPickerSearch] = useState('')
  const [pickerPage, setPickerPage] = useState(1)
  // Removals that would leave no Property, waiting for the person to confirm.
  const [confirming, setConfirming] = useState<number[] | null>(null)

  const savedIds = saved ?? []
  const current = (properties ?? []).filter((property) => savedIds.includes(property.id))
  const candidates = (properties ?? []).filter((property) => {
    const needle = pickerSearch.trim().toLowerCase()

    return needle === '' || `${property.name} ${property.siteUrl}`.toLowerCase().includes(needle)
  })

  // Asks before a removal that would leave the program on no Property, which is every Property.
  const guarded: UseStagedMembershipApi<Property> = {
    ...staged,
    stageRemove: (ids: number[]) => {
      const remaining = finalIds.filter((id) => !ids.includes(id))

      if (remaining.length === 0) {
        setConfirming(ids)
      } else {
        staged.stageRemove(ids)
      }
    },
  }

  const columns: ColumnDef<Property>[] = [
    { id: 'name', header: translate('Name'), cell: (property) => property.name },
    {
      id: 'siteUrl',
      header: translate('Site URL'),
      cell: (property) => <span className="break-all text-muted-foreground">{property.siteUrl}</span>,
    },
  ]

  if (error) {
    return (
      <Card data-testid="program-properties">
        <CardHeader>
          <CardTitle>{translate('Where does it run?')}</CardTitle>
        </CardHeader>
        <CardContent>
          <p role="alert" className="text-sm text-destructive">
            {error}
          </p>
        </CardContent>
      </Card>
    )
  }

  if (properties === null || saved === undefined) {
    return (
      <Card data-testid="program-properties">
        <CardHeader>
          <CardTitle>{translate('Where does it run?')}</CardTitle>
        </CardHeader>
        <CardContent>
          <LoadingSpinner />
        </CardContent>
      </Card>
    )
  }

  return (
    <Card data-testid="program-properties">
      <CardHeader>
        <CardTitle className="inline-flex items-center">
          {translate('Where does it run?')}
          <HelpTooltip topic="program-properties" side="right" />
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        <RadioGroup
          value={reach}
          onValueChange={(value) => setReach(value as ProgramReach)}
          aria-label={translate('Where this program runs')}
        >
          <div className="flex items-start gap-2">
            <RadioGroupItem value="every" id="program-reach-every" className="mt-0.5" />
            <Label htmlFor="program-reach-every" className="font-normal leading-tight">
              <span className="font-medium">{translate('Runs on every property')}</span>
            </Label>
          </div>
          <div className="flex items-start gap-2">
            <RadioGroupItem value="chosen" id="program-reach-chosen" className="mt-0.5" />
            <Label htmlFor="program-reach-chosen" className="font-normal leading-tight">
              <span className="font-medium">{translate('Runs on the properties you choose')}</span>
            </Label>
          </div>
        </RadioGroup>

        {reach === 'chosen' ? (
          <StagedMembershipManager<Property, Property>
            requires={{ action: 'update', target: 'program' }}
            title={translate('Properties')}
            currentItems={current}
            currentColumns={columns}
            emptyCurrentMessage={translate('No property chosen yet. Click Add properties to choose some.')}
            getCurrentStagingId={(property) => property.id}
            staged={guarded}
            pendingAdditionColumns={columns}
            getCandidateStagingId={(property) => property.id}
            pickerTitle={translate('Add properties to this program')}
            pickerDescription={translate('Search and select properties. Selections are staged. Click Update to save.')}
            pickerCandidates={candidates.slice((pickerPage - 1) * PICKER_PER_PAGE, pickerPage * PICKER_PER_PAGE)}
            pickerColumns={columns}
            pickerPagination={{
              page: pickerPage,
              perPage: PICKER_PER_PAGE,
              total: candidates.length,
              totalPages: Math.max(1, Math.ceil(candidates.length / PICKER_PER_PAGE)),
            }}
            onPickerParamsChange={({ search, page }) => {
              setPickerSearch(search)
              setPickerPage(page)
            }}
            onOpenPicker={() => {
              setPickerSearch('')
              setPickerPage(1)
            }}
            addButtonLabel={translate('Add properties')}
          />
        ) : null}
      </CardContent>

      <Dialog open={confirming !== null} onOpenChange={(open) => !open && setConfirming(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Run this program on every property?')}</DialogTitle>
            <DialogDescription>
              {translate(
                'Taking off its last property makes it run on every property, including ones you add later. To stop it instead, set its status to Inactive.'
              )}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setConfirming(null)}>
              {translate('Cancel')}
            </Button>
            <Button
              type="button"
              onClick={() => {
                if (confirming) staged.stageRemove(confirming)
                setReach('every')
                setConfirming(null)
              }}
            >
              {translate('Run on every property')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </Card>
  )
}

/**
 * Where a program runs, as one line for the Configuration card on its page:
 * the Properties by name, each a link, or Every property. A read that fails
 * says so, so it never reads as Every property.
 */
export function ProgramPropertiesLine({ programId }: { programId: number }) {
  const { translate } = useTranslation()
  const { properties, error: listError } = usePropertyList()
  const [saved, setSaved] = useState<number[] | null | undefined>(undefined)
  const [readError, setReadError] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false

    programPropertiesApi
      .get(programId)
      .then((ids) => {
        if (!cancelled) setSaved(ids)
      })
      .catch((err) => {
        if (!cancelled)
          setReadError(err instanceof Error ? err.message : translate('Failed to load where this program runs.'))
      })

    return () => {
      cancelled = true
    }
  }, [programId, translate])

  const error = readError ?? listError

  if (error) {
    return (
      <span className="text-sm text-destructive" role="alert">
        {translate('Could not load where this program runs.')}
      </span>
    )
  }

  if (saved === undefined || properties === null) {
    return <span className="text-muted-foreground">…</span>
  }

  if (saved === null || saved.length === 0) {
    return <span data-testid="program-properties-summary">{translate('Every property')}</span>
  }

  return (
    <span data-testid="program-properties-summary">
      {saved.map((id, index) => {
        const property = properties.find((entry) => entry.id === id)

        return (
          <span key={id}>
            {index > 0 ? ', ' : null}
            {property ? (
              <Link to={`/properties/${id}`} className="text-primary hover:underline">
                {property.name}
              </Link>
            ) : (
              translate('Property #%d').replace('%d', String(id))
            )}
          </span>
        )
      })}
    </span>
  )
}
