import { Checkbox, Label } from '@service/components/ui'
import { HelpTooltip, type HelpTopic } from '@service/components/help'

export type TransactionCompilerKey = string

interface TransactionCompilerOption {
  id: string
  label: string
  description?: string
  helpTopic?: HelpTopic
}

interface TransactionCompilerListProps {
  options: TransactionCompilerOption[]
  enabled: Record<string, boolean>
  onToggle: (id: string, enabled: boolean) => void
  renderLineItemOptions?: () => React.ReactNode
  onLearnMore?: (topic: HelpTopic) => void
}

export function TransactionCompilerList({
  options,
  enabled,
  onToggle,
  renderLineItemOptions,
  onLearnMore,
}: TransactionCompilerListProps) {
  return (
    <div className="space-y-4">
      {options.map((option) => {
        const isChecked = enabled[option.id]
        const hasDescription = !!option.description
        const isLineItems = option.id === 'includeLineItems'

        if (isLineItems && renderLineItemOptions) {
          return (
            <div key={option.id} className="space-y-2">
              <div className="flex items-center space-x-2">
                <Checkbox
                  id={option.id}
                  checked={isChecked}
                  onCheckedChange={(checked) => onToggle(option.id, checked === true)}
                />
                <Label htmlFor={option.id} className="font-normal flex items-center">
                  {option.label}
                  {option.helpTopic && (
                    <HelpTooltip topic={option.helpTopic} side="right" onLearnMore={onLearnMore} />
                  )}
                </Label>
              </div>
              {isChecked && <div className="ml-6 pl-4 border-l space-y-3">{renderLineItemOptions()}</div>}
            </div>
          )
        }

        return (
          <div key={option.id} className={hasDescription ? 'flex items-start space-x-2' : 'flex items-center space-x-2'}>
            <Checkbox
              id={option.id}
              checked={isChecked}
              onCheckedChange={(checked) => onToggle(option.id, checked === true)}
            />
            <div className={hasDescription ? 'grid gap-0.5 leading-none' : ''}>
              <Label htmlFor={option.id} className="font-normal flex items-center">
                {option.label}
                {option.helpTopic && (
                  <HelpTooltip topic={option.helpTopic} side="right" onLearnMore={onLearnMore} />
                )}
              </Label>
              {option.description && (
                <p className="text-sm text-muted-foreground">{option.description}</p>
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}
