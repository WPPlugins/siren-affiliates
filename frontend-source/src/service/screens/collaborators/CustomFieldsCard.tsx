import { useState, type FormEvent } from 'react'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { collaboratorsApi } from '@service/api/collaborators'
import type { CollaboratorCustomFields } from '@core/types/collaborator'
import { CUSTOM_FIELD_VALUE_LENGTH, toCustomFieldKey } from '@core/utils/customFieldKey'
import { useTranslation } from '@service/i18n'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
} from '@service/components/ui'
import { useCan } from '@service/components/permissions'

type Editing =
  | { mode: 'add' }
  | { mode: 'edit'; key: string }
  | { mode: 'remove'; key: string }

interface CustomFieldsCardProps {
  collaboratorId: number
  /**
   * The fields the collaborator holds, by key, when the card opens. The card
   * keeps what it saves from there, so give it a `key` per collaborator.
   */
  fields: CollaboratorCustomFields
}

/**
 * The collaborator page's Custom fields card: any extra details the merchant
 * keeps about this collaborator, as a name and a value. Each can be edited or
 * removed, and "Add field" adds one. A name becomes a key such as
 * `old_affiliate_id`, which notification emails can use as a merge tag.
 */
export function CustomFieldsCard({ collaboratorId, fields: initial }: CustomFieldsCardProps) {
  const { translate } = useTranslation()
  // The fields are part of the collaborator's record.
  const canChange = useCan('update', 'collaborator')
  const [fields, setFields] = useState<CollaboratorCustomFields>(initial)
  const [editing, setEditing] = useState<Editing | null>(null)
  const [name, setName] = useState('')
  const [value, setValue] = useState('')
  const [saving, setSaving] = useState(false)

  const keys = Object.keys(fields).sort()
  const newKey = editing?.mode === 'add' ? toCustomFieldKey(name) : null
  const key = editing?.mode === 'add' ? newKey : editing?.key ?? null
  const replaces = editing?.mode === 'add' && newKey !== null && newKey in fields

  const open = (next: Editing) => {
    setEditing(next)
    setName('')
    setValue(next.mode === 'edit' ? fields[next.key] ?? '' : '')
  }

  const close = () => {
    if (!saving) {
      setEditing(null)
    }
  }

  const save = async (changes: CollaboratorCustomFields, done: string) => {
    setSaving(true)
    try {
      setFields(await collaboratorsApi.updateFields(collaboratorId, changes))
      toast.success(done)
      setEditing(null)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The custom field could not be saved.'))
    } finally {
      setSaving(false)
    }
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()

    if (key === null || value.trim() === '') {
      return
    }

    await save({ [key]: value }, translate('Custom field saved'))
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <CardTitle>{translate('Custom fields')}</CardTitle>
            <CardDescription>{translate('Extra details you keep about this collaborator')}</CardDescription>
          </div>
          {canChange && (
            <Button variant="outline" size="sm" onClick={() => open({ mode: 'add' })}>
              <Plus className="h-3.5 w-3.5 mr-1" />
              {translate('Add field')}
            </Button>
          )}
        </div>
      </CardHeader>
      <CardContent>
        {keys.length > 0 ? (
          <ul className="space-y-3">
            {keys.map((fieldKey) => (
              <li key={fieldKey} className="flex items-start justify-between gap-2">
                <dl className="min-w-0 flex-1">
                  <dt className="text-sm text-muted-foreground font-mono break-all">{fieldKey}</dt>
                  <dd className="font-medium break-words whitespace-pre-wrap">{fields[fieldKey]}</dd>
                </dl>
                {canChange && (
                <div className="flex shrink-0 items-center gap-1">
                  <Button
                    variant="ghost"
                    size="icon"
                    className="h-8 w-8"
                    aria-label={translate('Edit %s').replace('%s', fieldKey)}
                    onClick={() => open({ mode: 'edit', key: fieldKey })}
                  >
                    <Pencil className="h-4 w-4" />
                  </Button>
                  <Button
                    variant="ghost"
                    size="icon"
                    className="h-8 w-8"
                    aria-label={translate('Remove %s').replace('%s', fieldKey)}
                    onClick={() => open({ mode: 'remove', key: fieldKey })}
                  >
                    <Trash2 className="h-4 w-4" />
                  </Button>
                </div>
                )}
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-muted-foreground text-sm">{translate('No custom fields yet.')}</p>
        )}
      </CardContent>

      <Dialog open={editing !== null && editing.mode !== 'remove'} onOpenChange={(isOpen) => { if (!isOpen) close() }}>
        <DialogContent className="sm:max-w-md">
          <form onSubmit={submit} className="space-y-4">
            <DialogHeader>
              <DialogTitle>{editing?.mode === 'edit' ? translate('Edit custom field') : translate('Add custom field')}</DialogTitle>
              <DialogDescription>
                {editing?.mode === 'edit'
                  ? <span className="font-mono break-all">{editing.key}</span>
                  : translate('Keep any detail about this collaborator, such as the ID they had in another system.')}
              </DialogDescription>
            </DialogHeader>

            {editing?.mode === 'add' && (
              <div className="space-y-2">
                <Label htmlFor="custom-field-name">{translate('Name')}</Label>
                <Input
                  id="custom-field-name"
                  value={name}
                  onChange={(event) => setName(event.target.value)}
                  placeholder={translate('Shirt size')}
                  autoFocus
                />
                <p className="text-xs text-muted-foreground" aria-live="polite">
                  {name.trim() === ''
                    ? translate('Letters, digits and spaces work best.')
                    : newKey === null
                      ? translate('Use at least one letter or digit.')
                      : (
                        <>
                          {translate('Saved as')} <span className="font-mono break-all">{newKey}</span>.
                          {replaces && ` ${translate('This replaces the value it has now.')}`}
                        </>
                      )}
                </p>
              </div>
            )}

            <div className="space-y-2">
              <Label htmlFor="custom-field-value">{translate('Value')}</Label>
              <textarea
                id="custom-field-value"
                value={value}
                onChange={(event) => setValue(event.target.value)}
                maxLength={CUSTOM_FIELD_VALUE_LENGTH}
                rows={3}
                autoFocus={editing?.mode === 'edit'}
                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 md:text-sm"
              />
              <p className="text-xs text-muted-foreground">
                {`${value.length} / ${CUSTOM_FIELD_VALUE_LENGTH}`}
              </p>
            </div>

            <DialogFooter className="gap-2">
              <Button type="button" variant="outline" onClick={close} disabled={saving}>
                {translate('Cancel')}
              </Button>
              <Button type="submit" disabled={saving || key === null || value.trim() === ''}>
                {saving ? translate('Saving...') : translate('Save')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={editing?.mode === 'remove'} onOpenChange={(isOpen) => { if (!isOpen) close() }}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{translate('Remove custom field?')}</DialogTitle>
            <DialogDescription>
              {editing?.mode === 'remove'
                ? translate('%s is removed from this collaborator.').replace('%s', editing.key)
                : null}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter className="gap-2">
            <Button variant="outline" onClick={close} disabled={saving}>
              {translate('Cancel')}
            </Button>
            <Button
              variant="destructive"
              disabled={saving}
              onClick={() => editing?.mode === 'remove' && void save({ [editing.key]: '' }, translate('Custom field removed'))}
            >
              {saving ? translate('Removing...') : translate('Remove')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </Card>
  )
}
