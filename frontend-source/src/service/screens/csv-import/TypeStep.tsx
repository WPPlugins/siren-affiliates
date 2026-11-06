import { Label, RadioGroup, RadioGroupItem } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { RegisteredImportType } from './importTypes'

/**
 * What the file holds. Siren picks the type whose fields best fit the
 * headers, and the merchant confirms it or picks another.
 */
export function TypeStep({
  suggestions,
  chosen,
  onChoose,
}: {
  suggestions: Array<{ type: RegisteredImportType; score: number }>
  chosen: string | null
  onChoose: (type: string) => void
}) {
  const { translate } = useTranslation()
  const best = suggestions[0]

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">
        {best && best.score > 0
          ? translate('Siren picked this from the file’s column headers. Change it if it’s wrong.')
          : translate('Siren couldn’t tell from the column headers. Pick what each row is.')}
      </p>
      <RadioGroup value={chosen ?? ''} onValueChange={onChoose} aria-label={translate('What’s in this file?')} className="gap-3">
        {suggestions.map(({ type, score }) => (
          <div key={type.type} className="flex items-start space-x-3 rounded-md border p-4">
            <RadioGroupItem value={type.type} id={`importType-${type.type}`} className="mt-0.5" />
            <Label htmlFor={`importType-${type.type}`} className="font-normal leading-snug">
              <span className="block font-medium">
                {translate(type.name)}
                {type === best?.type && score > 0 && <span className="ml-2 text-xs font-normal text-muted-foreground">{translate('Suggested')}</span>}
              </span>
              <span className="block text-sm text-muted-foreground">{translate(type.description)}</span>
            </Label>
          </div>
        ))}
      </RadioGroup>
    </div>
  )
}
