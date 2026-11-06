import { Checkbox, Label, RadioGroup, RadioGroupItem } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { ImportChoicesStepProps } from '../../csv-import/types'
import { canUseDistributors, canUseGroups } from './plan'
import type { ImportChoices, ImportLists, NamedRecord } from './recipe'

function Ticks({
  legend,
  options,
  chosen,
  idPrefix,
  onToggle,
  empty,
}: {
  legend: string
  options: NamedRecord[]
  chosen: number[]
  idPrefix: string
  onToggle: (id: number) => void
  empty: string
}) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{legend}</legend>
      {options.length === 0 ? (
        <p className="text-sm text-muted-foreground">{empty}</p>
      ) : (
        <div className="grid gap-2 sm:grid-cols-2">
          {options.map((option) => (
            <div key={option.id} className="flex items-start space-x-2">
              <Checkbox id={`${idPrefix}-${option.id}`} checked={chosen.includes(option.id)} onCheckedChange={() => onToggle(option.id)} className="mt-0.5" />
              <Label htmlFor={`${idPrefix}-${option.id}`} className="break-words font-normal">
                {option.name}
              </Label>
            </div>
          ))}
        </div>
      )}
    </fieldset>
  )
}

function Choice({ value, id, label, detail }: { value: string; id: string; label: string; detail?: string }) {
  return (
    <div className="flex items-start space-x-2">
      <RadioGroupItem value={value} id={id} className="mt-0.5" />
      <Label htmlFor={id} className="font-normal leading-snug">
        <span className="block">{label}</span>
        {detail && <span className="block text-sm text-muted-foreground">{detail}</span>}
      </Label>
    </div>
  )
}

const toggle = (list: number[], id: number) => (list.includes(id) ? list.filter((each) => each !== id) : [...list, id])

/**
 * What everyone in the file gets: the programs, distributors and groups they
 * join, how they join, any email they get, and what happens to people already
 * in Siren.
 */
export function ChoicesStep({ lookups: lists, planAllows, choices, onChange, editor: Editor, compact }: ImportChoicesStepProps<ImportChoices, ImportLists>) {
  const { translate } = useTranslation()
  const showDistributors = canUseDistributors(planAllows)
  const showGroups = canUseGroups(planAllows)
  const programNames = lists.programs.filter((program) => choices.programIds.includes(program.id)).map((program) => program.name)
  const emails = Editor !== null
  const writesEmail = emails && (choices.mode === 'invite' || choices.sendEmail)

  return (
    <div className="space-y-8">
      <div className="space-y-6">
        <Ticks
          legend={translate('Programs everyone joins')}
          options={lists.programs}
          chosen={choices.programIds}
          idPrefix="importProgram"
          onToggle={(id) => onChange({ programIds: toggle(choices.programIds, id) })}
          empty={translate('No programs yet.')}
        />
        {showDistributors && (
          <Ticks
            legend={translate('Distributors everyone joins')}
            options={lists.distributors}
            chosen={choices.distributorIds}
            idPrefix="importDistributor"
            onToggle={(id) => onChange({ distributorIds: toggle(choices.distributorIds, id) })}
            empty={translate('No distributors yet.')}
          />
        )}
        {showGroups && (
          <Ticks
            legend={translate('Collaborator groups everyone joins')}
            options={lists.groups}
            chosen={choices.groupIds}
            idPrefix="importGroup"
            onToggle={(id) => onChange({ groupIds: toggle(choices.groupIds, id) })}
            empty={translate('No collaborator groups yet.')}
          />
        )}
        <p className="text-xs text-muted-foreground">
          {translate('These add to any programs, distributors or groups a row names in its own columns.')}
        </p>
      </div>

      {emails && (
        <fieldset className="space-y-3">
          <legend className="text-sm font-medium">{translate('How do they join?')}</legend>
          <RadioGroup value={choices.mode} onValueChange={(value) => onChange({ mode: value === 'invite' ? 'invite' : 'direct' })}>
            <Choice value="direct" id="importModeDirect" label={translate('Add them directly')} detail={translate('They are collaborators as soon as the import finishes.')} />
            <Choice value="invite" id="importModeInvite" label={translate('Send them invitations')} detail={translate('They show as Invited until they accept.')} />
          </RadioGroup>
        </fieldset>
      )}

      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">
          {emails && choices.mode === 'invite' ? translate('When they accept') : translate('Their status')}
        </legend>
        <RadioGroup value={choices.status} onValueChange={(value) => onChange({ status: value === 'pending' ? 'pending' : 'active' })}>
          <Choice value="active" id="importStatusActive" label={translate('Active')} detail={translate('They can start right away.')} />
          <Choice value="pending" id="importStatusPending" label={translate('Pending')} detail={translate('You review each one first.')} />
        </RadioGroup>
        <p className="text-xs text-muted-foreground">{translate('A Status column in your file wins for its row.')}</p>
      </fieldset>

      {emails && choices.mode === 'direct' && (
        <div className="flex items-start space-x-2">
          <Checkbox id="importSendEmail" checked={choices.sendEmail} onCheckedChange={(checked) => onChange({ sendEmail: checked === true })} className="mt-0.5" />
          <Label htmlFor="importSendEmail" className="font-normal leading-snug">
            {translate('Email these collaborators a link to set up their account')}
          </Label>
        </div>
      )}

      {writesEmail && Editor && (
        <Editor value={choices.message} onChange={(message) => onChange({ message })} programNames={programNames} compact={compact} />
      )}

      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">{translate('People already in Siren')}</legend>
        <p className="text-xs text-muted-foreground">{translate('Siren matches people by email address.')}</p>
        <OnExistingChoice value={choices.onExisting} onChange={(onExisting) => onChange({ onExisting })} idPrefix="importExisting" />
      </fieldset>
    </div>
  )
}

/** Beside the count of people already in Siren on the check screen. */
export function ExistingChoice({ choices, onChange }: { choices: ImportChoices; onChange: (patch: Partial<ImportChoices>) => void }) {
  return <OnExistingChoice value={choices.onExisting} onChange={(onExisting) => onChange({ onExisting })} idPrefix="previewExisting" />
}

/** Update people already in Siren, or leave them as they are. */
function OnExistingChoice({
  value,
  onChange,
  idPrefix,
}: {
  value: ImportChoices['onExisting']
  onChange: (value: ImportChoices['onExisting']) => void
  idPrefix: string
}) {
  const { translate } = useTranslation()
  return (
    <RadioGroup value={value} onValueChange={(next) => onChange(next === 'skip' ? 'skip' : 'update')} aria-label={translate('People already in Siren')}>
      <Choice value="update" id={`${idPrefix}Update`} label={translate('Update them')} detail={translate('Their name, status, referral code and custom fields change to match the file.')} />
      <Choice value="skip" id={`${idPrefix}Skip`} label={translate('Leave them as they are')} />
    </RadioGroup>
  )
}
