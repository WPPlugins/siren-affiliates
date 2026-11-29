import { Checkbox, Label } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { SaleRuleOption, SaleRuleValues } from '@core/types/sale-rule'

interface SaleRulesBlockProps {
  /** Every rule the server registers, in its order. */
  rules: SaleRuleOption[]
  /** The record's saved values, by rule id, or undefined on a new record, which shows each default. */
  saved: SaleRuleValues | undefined
  /** The rules a person changed, by rule id. */
  changes?: SaleRuleValues
  /** Called with every change from the saved values once a box changes, or undefined when none is left. */
  onChange: (changes: SaleRuleValues | undefined) => void
  loading?: boolean
  /** The rules could not be listed. */
  failed?: boolean
  /** The record was read without its rules. */
  unread?: boolean
  /** Prefix for the checkbox ids, so two blocks on a page stay apart. */
  idPrefix?: string
}

/**
 * The "Sale rules" block of the program and distributor builders: one
 * checkbox per rule the server registers, each with its name and sentence.
 * It is drawn on every edition, outside the customer filters and their plan
 * gate. See the architecture note on own purchases, section 9.
 *
 * A saved record shows its saved values. When they, or the rules, could not
 * be read, it shows the load error in place of the boxes, never a default.
 */
export function SaleRulesBlock({ rules, saved, changes = {}, onChange, loading = false, failed = false, unread = false, idPrefix = 'sale-rule' }: SaleRulesBlockProps) {
  const { translate } = useTranslation()
  const headingId = `${idPrefix}s-heading`

  if (loading) {
    return <p className="text-sm text-muted-foreground">{translate('Loading sale rules…')}</p>
  }

  const missing = saved !== undefined && rules.some((rule) => typeof saved[rule.id] !== 'boolean')

  if (rules.length === 0 && !failed && !unread) return null

  const before = (rule: SaleRuleOption): boolean => saved?.[rule.id] ?? rule.default
  const shown = (rule: SaleRuleOption): boolean => changes[rule.id] ?? before(rule)
  const toggle = (rule: SaleRuleOption, checked: boolean) => {
    const next: SaleRuleValues = { ...changes }
    if (checked === before(rule)) delete next[rule.id]
    else next[rule.id] = checked
    onChange(Object.keys(next).length > 0 ? next : undefined)
  }

  return (
    <div role="group" aria-labelledby={headingId} className="space-y-2" id={`${idPrefix}s`}>
      <h3 id={headingId} className="text-sm font-medium">
        {translate('Sale rules')}
      </h3>
      {failed || unread || missing ? (
        <p role="alert" className="text-sm text-destructive">
          {translate('Siren could not load the sale rules, so a save leaves them as they are. Reload the page to change them.')}
        </p>
      ) : (
        <div className="space-y-3">
          {rules.map((rule) => {
            const inputId = `${idPrefix}-${rule.id}`
            const sentenceId = `${inputId}-description`
            return (
              <div key={rule.id} className="flex items-start gap-2">
                <Checkbox
                  id={inputId}
                  className="mt-0.5 shrink-0"
                  checked={shown(rule)}
                  aria-describedby={sentenceId}
                  onCheckedChange={(checked) => toggle(rule, checked === true)}
                />
                <div className="min-w-0 flex-1 space-y-0.5">
                  <Label htmlFor={inputId} className="font-normal">
                    {rule.name}
                  </Label>
                  <p id={sentenceId} className="text-sm text-muted-foreground">
                    {rule.description}
                  </p>
                </div>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
