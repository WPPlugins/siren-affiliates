import { useState } from 'react'
import type { ReactNode } from 'react'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { IncentiveConfig, ProgramStatus } from '@core/types/program'
import { incentiveConfigToCurrency } from '@core/utils/money'
import { resolveCurrencyDefinition } from '@core/utils/currency'
import { CalculationStrategyPicker } from '@service/components/CalculationStrategyPicker'
import { TransactionCompilerList } from '@service/components/commission-calculation'
import { CustomerFilterSelector } from '@service/components/customer-filter-selector'
import { CascadeLevelsDialog } from '@service/components/editor/CascadeLevelsDialog'
import { CollaboratorsSection } from '@service/components/editor/CollaboratorsSection'
import type { Permission } from '@service/components/permissions'
import { FieldGrid } from '@service/components/editor/FieldGrid'
import { LineItemFiltersSection } from '@service/components/editor/LineItemFiltersSection'
import { OptionCard } from '@service/components/editor/OptionCard'
import { TaxesConfirmDialog } from '@service/components/editor/TaxesConfirmDialog'
import { cascadeSummary, offeredCalculations } from '@service/components/editor/cascade'
import { EMPTY_LINE_ITEM_FILTERS } from '@service/components/editor/line-item-filters'
import { FormField } from '@service/components/form-field'
import { HelpTooltip, type HelpTopic } from '@service/components/help'
import { KeptTriggers } from '@service/components/kept-triggers/KeptTriggers'
import { isRemovedIn, unavailableTriggers } from '@service/components/kept-triggers/unavailableTriggers'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import { RegistryActionSelector } from '@service/components/registry-action-selector'
import { SaleRulesBlock } from '@service/components/sale-rules-block'
import {
  Button,
  Checkbox,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
  RadioGroup,
  RadioGroupItem,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { AmountInput } from '@service/components/ui/amount-input'
import { useTranslation } from '@service/i18n'
import { getFieldError, type ValidationError } from '@service/lib/validation'
import { fill } from '@service/i18n/text'
import { formatCurrencyOptionLabel } from '@service/utils/currency-formatter'
import { ProgramPropertiesCard } from '../ProgramPropertiesCard'
import { ProgramGroupField } from '@service/components/program-groups/ProgramGroupFieldSlot'
import type { ProgramPropertiesDraft } from '../useProgramPropertiesDraft'
import type { EngagementTypeValue, ProgramEditorValues } from './programEditorValues'
import type { ProgramSectionKey } from './programSections'
import type { ProgramEditorData } from './useProgramEditorData'
import type { CollaboratorGroupCleanupError, CollaboratorGroupCopyState } from '@service/components/collaborator-groups/CollaboratorGroupFieldSlot'

const CUSTOMER_LINKING_ACTION = 'bindCollaboratorToOpportunity'
const DEFAULT_ENGAGEMENT: EngagementTypeValue = { enabled: false, calculationType: 'fixed', calculationArgs: { value: 1 } }

/** Optional help topic for registry ids that have help content. */
const helpTopicByRegistryId: Record<string, HelpTopic> = {
  referredSiteVisit: 'site-visited',
  boundPostUsed: 'blog-post-visited',
  collaboratorProductSold: 'collaborator-product-sold',
  manual: 'manual-attribution',
  collaboratorFormSubmitted: 'collaborator-form-submitted',
  boundCouponUsed: 'coupon-code-used',
  opportunityBoundToCollaborator: 'linked-customer-purchase',
  saleFixedPerProduct: 'incentive-fixed-per-product',
  saleFixedPerTransaction: 'incentive-fixed-per-transaction',
  saleTransactionPercentage: 'incentive-percentage',
  leadFixed: 'incentive-fixed-per-lead',
  newestBindingWins: 'newest-engagement-wins',
  oldestBindingWins: 'oldest-engagement-wins',
  EveryBindingWins: 'every-engagement-wins',
  evenlySharedPool: 'evenly-shared-pool',
  performanceSharedPool: 'performance-shared-pool',
  topScoreWins: 'top-score-wins',
  includeDiscounts: 'account-for-discounts',
  includeFees: 'account-for-fees',
  includeShipping: 'account-for-shipping',
  includeTaxes: 'account-for-taxes',
  includeLineItems: 'commission-on-products',
}

/** The plain title of each engagement type the app ships. The registry's name shows under it. */
function engagementCopy(translate: (text: string) => string): Record<string, string> {
  return {
    referredSiteVisit: translate('They visit through a referral link'),
    boundPostUsed: translate('They visit a post a collaborator shared'),
    collaboratorProductSold: translate("They buy a collaborator's product"),
    manual: translate('You credit a collaborator by hand'),
    collaboratorFormSubmitted: translate('They submit a form a collaborator shared'),
    boundCouponUsed: translate("They use a collaborator's coupon code"),
    opportunityBoundToCollaborator: translate('They buy as a linked customer'),
  }
}

/** A cascade strategy takes its points by level, `pointsAtLayer1` and on. */
function isCascadeOption(option: CalculationStrategyOption): boolean {
  return option.requiredArgs.some((arg) => /^pointsAtLayer\d+$/.test(arg))
}

export interface ProgramSectionBodyProps {
  sectionKey: ProgramSectionKey
  values: ProgramEditorValues
  /** Changes the values. The wizard owns them. */
  onChange: (update: (current: ProgramEditorValues) => ProgramEditorValues) => void
  data: ProgramEditorData
  /** Field errors to show, from `validate`. */
  errors: ValidationError[]
  onLearnMore: (topic: HelpTopic) => void
  /** Where the program runs, on Siren Cloud. Left out on WordPress. */
  properties?: { draft: ProgramPropertiesDraft; error: string | null }
  /**
   * The post-conversion actions the saved program runs. A plan without
   * lifetime customer links still lists the one a program already runs, so
   * the edit screen can turn it off and on again. Left out, the actions picked
   * now stand in for it.
   */
  runningPostConversionActions?: string[]
  /**
   * How an engagement type is titled. The wizard says it in plain words ("They
   * visit through a referral link") with the registered name under it. The
   * edit screen, which people read by the registered name, titles it with that
   * name alone.
   */
  engagementTitles?: 'plain' | 'registered'
  /**
   * Which half of the "Before and after a sale" card (`rules`) to draw. The
   * wizard's "Before a sale" step draws `before`, the customer filters, and
   * its "After a sale" step draws `after`, auto-approve and the
   * post-conversion actions. Left out, as on the edit screen, both halves
   * show in that order.
   */
  rulesPart?: 'before' | 'after'
  /**
   * Set by the walkthrough, which has no Update button. "Who earns" then
   * edits the picked collaborators in the values as the person picks, in
   * place of staging them for an Update.
   */
  creating?: boolean
  /** The saved program, or null until the wizard's first save answers. */
  ownerId?: number | null
  /** The group save failed after the program saved. */
  programGroupError?: string
  /** Retries only the group write after that failure. */
  onRetryProgramGroup?: () => void
  collaboratorGroupCopy?: CollaboratorGroupCopyState | null
  collaboratorGroupError?: ReactNode | CollaboratorGroupCleanupError
}

/**
 * The controls of one program section, as the create wizard's step shows them.
 * Every string goes through `useTranslation()` or reads as the edit screen
 * words it, so the wizard and the edit cards offer the same choices.
 */
export function ProgramSectionBody(props: ProgramSectionBodyProps): ReactNode {
  switch (props.sectionKey) {
    case 'basics':
      return <BasicsBody {...props} />
    case 'who':
      return <WhoBody {...props} />
    case 'links':
      return <LinksBody {...props} />
    case 'rules':
      return <RulesBody {...props} />
    case 'credit':
      return <CreditBody {...props} />
    case 'sale':
      return <SaleBody {...props} />
    case 'earn':
      return <EarnBody {...props} />
  }
}

const patchOf = (onChange: ProgramSectionBodyProps['onChange']) => (patch: Partial<ProgramEditorValues>) =>
  onChange((current) => ({ ...current, ...patch }))

function BasicsBody({ values, onChange, data, errors, properties, creating = false, ownerId = null, programGroupError, onRetryProgramGroup }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const patch = patchOf(onChange)
  const payoutCurrency = resolveCurrencyDefinition(values.units, data.currencies)

  return (
    <div className="space-y-3">
      <FieldGrid columns="two">
      <FormField label={translate('Name')} htmlFor="name" required error={getFieldError(errors, 'name')}>
        <Input id="name" value={values.name} onChange={(e) => patch({ name: e.target.value })} placeholder={translate('e.g., Referral Program - Lead Gen')} />
      </FormField>

      <FormField label={translate('Description')} htmlFor="description" error={getFieldError(errors, 'description')}>
        <Input id="description" value={values.description} onChange={(e) => patch({ description: e.target.value })} placeholder={translate('Describe what this program offers')} />
      </FormField>
      </FieldGrid>

      <FieldGrid columns="two">
        <div className="space-y-2">
          <Label htmlFor="status">{translate('Status')}</Label>
          <Select value={values.status} onValueChange={(value: ProgramStatus) => patch({ status: value })}>
            <SelectTrigger id="status">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="active">{translate('Active')}</SelectItem>
              <SelectItem value="inactive">{translate('Inactive')}</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <FormField label={translate('Currency')} htmlFor="units" required error={getFieldError(errors, 'units')}>
          <Select
            value={values.units}
            onValueChange={(value) => {
              if (!value || value === values.units) return
              // A typed payout keeps the number the person sees. Five dollars (stored 500) becomes five points (stored 5).
              const next = resolveCurrencyDefinition(value, data.currencies)
              onChange((current) => ({ ...current, units: value, incentiveConfig: incentiveConfigToCurrency(current.incentiveConfig, payoutCurrency, next) }))
            }}
            onOpenChange={(isOpen) => {
              if (isOpen && !data.currenciesLoaded && !data.currenciesLoading) data.fetchCurrencies()
            }}
          >
            <SelectTrigger id="units">
              <SelectValue placeholder={translate('Select currency')} />
            </SelectTrigger>
            <SelectContent>
              {data.currenciesLoading ? (
                <div className="px-3 py-2 text-sm text-muted-foreground">{translate('Loading currencies...')}</div>
              ) : data.currencies.length > 0 ? (
                data.currencies.map((currency) => (
                  <SelectItem key={currency.code} value={currency.code}>
                    {formatCurrencyOptionLabel(currency)}
                  </SelectItem>
                ))
              ) : (
                <div className="px-3 py-2 text-sm text-muted-foreground">{translate('No currencies available')}</div>
              )}
            </SelectContent>
          </Select>
        </FormField>

      </FieldGrid>

      {data.supportsProgramGroups && import.meta.env.FEATURE_PROGRAM_GROUPS && (
        data.programGroupsFailed ? (
          <p role="alert" className="text-sm text-destructive">{translate("Program groups couldn't be loaded")}</p>
        ) : <ProgramGroupField
          value={values.programGroupChoice}
          onChange={(programGroupChoice) => onChange((current) => ({
            ...current,
            programGroupChoice,
            programGroupId: programGroupChoice.kind === 'picked' || programGroupChoice.kind === 'change'
              ? programGroupChoice.id
              : programGroupChoice.kind === 'none'
                ? null
                : current.programGroupId,
          }))}
          owner={{ id: ownerId, name: values.name, previousGroupId: values.programGroupOriginalId }}
          error={programGroupError}
          onRetry={onRetryProgramGroup}
          pendingHint={creating ? translate('Saved when you finish setup.') : undefined}
        />
      )}

      {properties && (
        <div className="space-y-2">
          <ProgramPropertiesCard draft={properties.draft} />
          {properties.error ? (
            <p role="alert" className="text-sm text-destructive">
              {properties.error}
            </p>
          ) : null}
        </div>
      )}
    </div>
  )
}

function WhoBody({ values, onChange, data, creating, ownerId = null, collaboratorGroupCopy, collaboratorGroupError }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const patch = patchOf(onChange)
  const shared = {
    recordKind: 'program' as const,
    requires: [{ action: 'create', target: 'collaborator_program' }, { action: 'delete', target: 'collaborator_program' }] as Permission[],
    value: values.earners,
    onChange: (earners: ProgramEditorValues['earners']) => patch({ earners }),
    groups: data.collaboratorGroups,
    groupStructures: data.groupStructures,
    ownerId,
    ownerName: values.name,
    pendingHint: creating ? translate('Saved when you finish setup.') : undefined,
    groupCopy: collaboratorGroupCopy,
    groupError: collaboratorGroupError,
    candidates: data.candidates,
    candidatesLoading: data.candidatesLoading,
    candidatePagination: data.candidatePagination,
    onCandidateParamsChange: data.requestCandidates,
  }

  if (creating) {
    return (
      <CollaboratorsSection
        {...shared}
        mode="direct"
        currentCollaborators={data.pickedCollaborators(values.earners.collaboratorIds)}
        onDirectAdd={(added) => {
          data.rememberCollaborators(added)
          onChange((current) => ({
            ...current,
            earners: { ...current.earners, collaboratorIds: [...current.earners.collaboratorIds, ...added.map((c) => c.id).filter((id) => !current.earners.collaboratorIds.includes(id))] },
          }))
        }}
        onDirectRemove={(ids) =>
          onChange((current) => ({ ...current, earners: { ...current.earners, collaboratorIds: current.earners.collaboratorIds.filter((id) => !ids.includes(id)) } }))
        }
      />
    )
  }

  return (
    <CollaboratorsSection
      {...shared}
      currentCollaborators={data.candidates.filter((collaborator) => values.earners.collaboratorIds.includes(collaborator.id))}
      staged={data.staged}
    />
  )
}

function LinksBody({ values, onChange, data, errors, onLearnMore, engagementTitles = 'plain' }: ProgramSectionBodyProps) {
  const i18n = useTranslation()
  const { translate } = i18n
  const patch = patchOf(onChange)
  const [levelsFor, setLevelsFor] = useState<string | null>(null)
  const copy = engagementTitles === 'plain' ? engagementCopy(translate) : {}

  const updateEngagement = (type: string, change: Partial<EngagementTypeValue>) =>
    onChange((current) => ({
      ...current,
      engagementTypes: { ...current.engagementTypes, [type]: { ...(current.engagementTypes[type] ?? DEFAULT_ENGAGEMENT), ...change } },
    }))
  const updateEngagementArg = (type: string, key: string, value: unknown) =>
    onChange((current) => {
      const entry = current.engagementTypes[type] ?? DEFAULT_ENGAGEMENT
      return { ...current, engagementTypes: { ...current.engagementTypes, [type]: { ...entry, calculationArgs: { ...entry.calculationArgs, [key]: value } } } }
    })

  const offeredFor = (calculationType?: string) =>
    offeredCalculations(data.engagementCalculationOptions, data.earnerSource, data.groupStructures, data.cascadeAllowed, calculationType)

  // An archived trigger, such as one of the org's own events, shows only where
  // the program already holds it, so saving keeps it and nothing new picks it.
  const heldTypes = Object.keys(values.engagementTypes)
  const shownEngagementTypes = data.engagementTypes.filter((type) => !type.archived || heldTypes.includes(type.id))
  // Triggers the program holds that this setup doesn't offer. The server keeps
  // them on save unless the save names them for removal.
  const keptEngagementTypes = unavailableTriggers(
    Object.entries(values.engagementTypes).map(([type, entry]) => ({ type, calculationType: entry.calculationType, calculationArgs: entry.calculationArgs })),
    data.engagementTypes,
  )

  const levelsType = levelsFor === null ? null : data.engagementTypes.find((entry) => entry.id === levelsFor)
  const levelsEntry = levelsFor === null ? undefined : values.engagementTypes[levelsFor]
  const levelsCascades = offeredFor(levelsEntry?.calculationType).filter(isCascadeOption)

  return (
    <div className="space-y-3">
      {data.engagementTypesLoading ? (
        <div className="text-sm text-muted-foreground">{translate('Loading engagement types...')}</div>
      ) : shownEngagementTypes.length === 0 ? (
        <div className="text-sm text-muted-foreground">{translate('No engagement types available. Please check your backend configuration.')}</div>
      ) : (
        <div className="grid items-start gap-2 [&>*]:min-w-0 xl:grid-cols-2">
        {shownEngagementTypes.map((regType) => {
          const entry = values.engagementTypes[regType.id]
          const offered = offeredFor(entry?.calculationType)
          const cascades = offered.filter(isCascadeOption)
          const selected = offered.find((option) => option.id === entry?.calculationType)
          const onCascade = selected !== undefined && isCascadeOption(selected)
          // Points by level have their own dialog, so the picker shows no level inputs.
          const pickerOptions = offered.map((option) =>
            isCascadeOption(option) ? { ...option, requiredArgs: option.requiredArgs.filter((arg) => !/^pointsAtLayer\d+$/.test(arg)) } : option,
          )

          return (
            <OptionCard
              key={regType.id}
              id={`engagement-${regType.id}`}
              kind="checkbox"
              title={copy[regType.id] ?? regType.name}
              technicalTerm={copy[regType.id] ? regType.name : undefined}
              planTag={regType.archived ? translate('Archived') : undefined}
              help={helpTopicByRegistryId[regType.id] ? <HelpTooltip topic={helpTopicByRegistryId[regType.id]} side="right" onLearnMore={onLearnMore} /> : undefined}
              checked={entry?.enabled ?? false}
              onCheckedChange={(checked) => updateEngagement(regType.id, { enabled: checked })}
            >
              <div className="space-y-2">
                <CalculationStrategyPicker
                  options={pickerOptions}
                  value={entry?.calculationType ?? 'fixed'}
                  args={entry?.calculationArgs ?? {}}
                  onChangeStrategy={(id) => updateEngagement(regType.id, { calculationType: id })}
                  onChangeArg={(key, value) => updateEngagementArg(regType.id, key, value)}
                  idPrefix={`engagement-calc-${regType.id}`}
                  label="Calculation"
                  helpTopic="engagement-calculation"
                  helpTopicByArg={{ value: 'engagement-points' }}
                  onHelpLearnMore={onLearnMore}
                />
                {cascades.length > 0 && (
                  <div className="flex flex-wrap items-center gap-3">
                    {onCascade && <p className="text-sm text-muted-foreground">{cascadeSummary(entry?.calculationArgs ?? {}, i18n)}</p>}
                    <Button type="button" variant="outline" size="sm" onClick={() => setLevelsFor(regType.id)}>
                      {translate('Manage levels')}
                    </Button>
                  </div>
                )}
              </div>
            </OptionCard>
          )
        })}
        </div>
      )}
      <KeptTriggers
        triggers={keptEngagementTypes}
        isRemoved={(type) => isRemovedIn(values.engagementTypes, type)}
        onRemovedChange={(type, removed) => updateEngagement(type, { enabled: !removed })}
        calculations={data.engagementCalculationOptions}
        idPrefix="kept-engagement"
      />

      <FormField
        className="max-w-md"
        label={
          <span>
            {translate('Engagement Expiration (Days)')}
            <HelpTooltip topic="expiration-days" onLearnMore={onLearnMore} />
          </span>
        }
        htmlFor="expirationDays"
        description={translate('How long an engagement remains valid. Leave empty for no expiration.')}
        error={getFieldError(errors, 'expirationDays')}
      >
        <Input
          id="expirationDays"
          type="number"
          min="0"
          value={values.expirationDays ?? ''}
          onChange={(e) => patch({ expirationDays: e.target.value ? parseInt(e.target.value) : null })}
          placeholder={translate('e.g., 90')}
        />
      </FormField>

      {levelsFor !== null && levelsType && (
        <CascadeLevelsDialog
          open
          onOpenChange={(isOpen) => !isOpen && setLevelsFor(null)}
          eventName={levelsType.name}
          recordName={values.name}
          groupDescription={
            data.boundGroup
              ? `${data.boundGroup.name}, ${data.boundStructure ? fill(translate('a {structure} group'), { structure: data.boundStructure.name.toLowerCase() }) : translate('a group')}`
              : ''
          }
          args={levelsEntry?.calculationArgs ?? {}}
          onSave={(args) => {
            const option = levelsCascades.find((candidate) => candidate.id === levelsEntry?.calculationType) ?? levelsCascades[0]
            if (option) updateEngagement(levelsFor, { calculationType: option.id, calculationArgs: args })
            setLevelsFor(null)
          }}
        />
      )}
    </div>
  )
}

function RulesBody({ values, onChange, data, runningPostConversionActions, rulesPart }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const before = rulesPart !== 'after'
  const after = rulesPart !== 'before'
  const patch = patchOf(onChange)

  const saleRules = data.saleRules ?? []
  // Every edition draws the sale rules, outside the customer filters' gate.
  const showSaleRules = before && (data.saleRulesLoading === true || data.saleRulesFailed === true || values.saleRulesUnread === true || saleRules.length > 0)
  const showCustomerFilters = before && data.shipsCustomerFilters && data.canUseCustomerFilters && (data.engagementFilterTypes ?? []).length > 0
  const showCustomerFiltersPrompt = before && data.showsCustomerFiltersPrompt && !(data.shipsCustomerFilters && data.canUseCustomerFilters)
  const showAutoApprove = after && values.incentiveType !== 'leadFixed'
  const showActions = after && data.postConversionActionTypes.length > 0
  const running = runningPostConversionActions ?? values.postConversionActions
  const withheldCustomerLinkingAction =
    !data.canLinkCustomers && data.postConversionActionTypes.some((option) => option.id === CUSTOMER_LINKING_ACTION && !running.includes(option.id))
  const offeredActions = data.postConversionActionTypes.filter(
    (option) => option.id !== CUSTOMER_LINKING_ACTION || data.canLinkCustomers || running.includes(option.id),
  )

  return (
    <div className="space-y-6">
      {showSaleRules && (
        <SaleRulesBlock
          rules={saleRules}
          saved={values.saleRules}
          changes={values.saleRuleChanges}
          onChange={(next) => patch({ saleRuleChanges: next })}
          loading={data.saleRulesLoading === true}
          failed={data.saleRulesFailed === true}
          unread={values.saleRulesUnread === true}
          idPrefix="program-sale-rule"
        />
      )}
      {showCustomerFiltersPrompt && (
        <div className="space-y-2" id="customer-filters">
          <h3 className="text-sm font-medium">{translate('Customer filters')}</h3>
          <p className="text-sm text-muted-foreground">{translate('Limit which customers create engagements for this program.')}</p>
          <PlanUpgradeNotice feature={translate('customer filters')} plan="plus" />
        </div>
      )}
      {showCustomerFilters && (
        <div className="space-y-2" id="customer-filters">
          <h3 className="text-sm font-medium">{translate('Customer filters')}</h3>
          <p className="text-sm text-muted-foreground">{translate('Optionally limit which customers create engagements for this program. Hover a filter for details.')}</p>
          <CustomerFilterSelector
            options={data.engagementFilterTypes}
            selected={values.engagementFilters}
            onChange={(next) => patch({ engagementFilters: next })}
            loading={data.engagementFiltersLoading}
            idPrefix="engagement-filter"
          />
        </div>
      )}
      {showAutoApprove && (
        <div className="flex items-center space-x-2">
          <Checkbox
            id="auto-approve"
            checked={values.incentiveConfig.autoApprove}
            onCheckedChange={(checked) => onChange((current) => ({ ...current, incentiveConfig: { ...current.incentiveConfig, autoApprove: checked === true } }))}
          />
          <Label htmlFor="auto-approve" className="font-normal">
            {translate('Auto Approve Completed Transactions')}
          </Label>
        </div>
      )}
      {showActions && (
        <div className="space-y-2" id="post-conversion-actions">
          <h3 className="text-sm font-medium">{translate('Post-conversion actions')}</h3>
          <p className="text-sm text-muted-foreground">{translate('Automatically run these actions whenever a conversion in this program is approved.')}</p>
          <RegistryActionSelector
            options={offeredActions}
            selected={values.postConversionActions}
            onChange={(next) => patch({ postConversionActions: next })}
            loading={data.postConversionActionsLoading}
            idPrefix="post-conversion-action"
          />
          {withheldCustomerLinkingAction && <PlanUpgradeNotice className="mt-3" feature={translate('lifetime customer links')} plan="plus" />}
        </div>
      )}
      {rulesPart === 'before' && !showSaleRules && !showCustomerFilters && !showCustomerFiltersPrompt && (
        <p className="text-sm text-muted-foreground">{translate('Your plan has no rules to set before a sale. Select Continue.')}</p>
      )}
      {rulesPart === 'after' && !showAutoApprove && !showActions && (
        <p className="text-sm text-muted-foreground">{translate('This program has no rules to set after a sale. Select Continue.')}</p>
      )}
    </div>
  )
}

function CreditBody({ values, onChange, data, onLearnMore }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const [pendingResolver, setPendingResolver] = useState<string | null>(null)

  if (data.incentiveResolversLoading) return <div className="text-sm text-muted-foreground">{translate('Loading attribution models...')}</div>
  if (data.incentiveResolvers.length === 0) {
    return <div className="text-sm text-muted-foreground">{translate('No attribution models available. Please check your backend configuration.')}</div>
  }

  return (
    <>
      <RadioGroup
        className="items-start gap-x-4 gap-y-1 xl:grid-cols-2"
        value={values.incentiveResolverType}
        onValueChange={(value: string) => {
          // "All Get Paid" multiplies costs, so it asks first.
          if (value === 'EveryBindingWins' && values.incentiveResolverType !== 'EveryBindingWins') setPendingResolver(value)
          else onChange((current) => ({ ...current, incentiveResolverType: value }))
        }}
      >
        {data.incentiveResolvers.map((regType) => (
          <div key={regType.id} className="flex items-start space-x-2 py-1">
            <RadioGroupItem value={regType.id} id={`resolver-${regType.id}`} className="mt-0.5" />
            <div className="grid gap-0.5 leading-none">
              <Label htmlFor={`resolver-${regType.id}`} className="font-normal flex items-center">
                {regType.name}
                {helpTopicByRegistryId[regType.id] && <HelpTooltip topic={helpTopicByRegistryId[regType.id]} side="right" onLearnMore={onLearnMore} />}
              </Label>
              {regType.description && <p className="text-sm text-muted-foreground">{regType.description}</p>}
            </div>
          </div>
        ))}
      </RadioGroup>

      <Dialog open={pendingResolver !== null} onOpenChange={(isOpen) => !isOpen && setPendingResolver(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Confirm: All Get Paid')}</DialogTitle>
            <DialogDescription className="space-y-3 pt-2">
              <span className="block font-semibold">{translate('This attribution model pays the FULL commission to EVERY collaborator.')}</span>
              <span className="block">
                {translate('Example: If your commission is $100 per order and 3 collaborators have engagements, you will pay $300 total ($100 × 3 collaborators).')}
              </span>
              <span className="block text-amber-700 dark:text-amber-400">{translate('This is not a split. Your payout costs multiply with each engaged collaborator.')}</span>
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPendingResolver(null)}>
              {translate('Cancel')}
            </Button>
            <Button
              type="button"
              onClick={() => {
                if (pendingResolver) onChange((current) => ({ ...current, incentiveResolverType: pendingResolver }))
                setPendingResolver(null)
              }}
            >
              {translate('I Understand, Enable It')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}

function SaleBody({ values, onChange, data, onLearnMore }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const patch = patchOf(onChange)
  const [confirmTaxes, setConfirmTaxes] = useState(false)

  const setCompiler = (type: string, enabled: boolean) =>
    onChange((current) => {
      if (current.transactionCompilers.includes(type) === enabled) return current
      return {
        ...current,
        transactionCompilers: enabled ? [...current.transactionCompilers, type] : current.transactionCompilers.filter((id) => id !== type),
        // Line item filters count only while line items do.
        ...(type === 'includeLineItems' && !enabled ? { lineItemFilters: EMPTY_LINE_ITEM_FILTERS } : {}),
      }
    })

  if (data.transactionCompilersLoading) return <div className="text-sm text-muted-foreground">{translate('Loading transaction compilers...')}</div>

  return (
    <>
      <TransactionCompilerList
        options={data.transactionCompilers.map((compiler) => ({
          id: compiler.id,
          label: compiler.name,
          description: compiler.description,
          helpTopic: helpTopicByRegistryId[compiler.id],
        }))}
        enabled={Object.fromEntries([
          ...data.transactionCompilers.map((compiler) => [compiler.id, values.transactionCompilers.includes(compiler.id)] as const),
          ...values.transactionCompilers.map((id) => [id, true] as const),
        ])}
        onToggle={(type, enabled) => (type === 'includeTaxes' && enabled && !values.transactionCompilers.includes('includeTaxes') ? setConfirmTaxes(true) : setCompiler(type, enabled))}
        renderLineItemOptions={() => (
          <LineItemFiltersSection
            recordKind="program"
            value={values.lineItemFilters}
            onChange={(lineItemFilters) => patch({ lineItemFilters })}
            categoriesSupported={data.categoriesSupported}
          />
        )}
        onLearnMore={onLearnMore}
      />
      <TaxesConfirmDialog open={confirmTaxes} onOpenChange={setConfirmTaxes} recordKind="program" onConfirm={() => setCompiler('includeTaxes', true)} />
    </>
  )
}

function EarnBody({ values, onChange, data, errors, onLearnMore }: ProgramSectionBodyProps) {
  const { translate } = useTranslation()
  const payoutCurrency = resolveCurrencyDefinition(values.units, data.currencies)
  const activeConversionTypes = Array.isArray(values.incentiveConfig.activeConversionTypes) ? values.incentiveConfig.activeConversionTypes : []

  const updateConfig = <K extends keyof IncentiveConfig>(key: K, value: IncentiveConfig[K]) =>
    onChange((current) => ({ ...current, incentiveConfig: { ...current.incentiveConfig, [key]: value } }))

  const conversionOptionsFor = (incentiveTypeId: string) => data.conversionTypesByIncentive[incentiveTypeId] || []

  const changeIncentiveType = (incentiveType: string) => {
    const supported = conversionOptionsFor(incentiveType)
    onChange((current) => {
      if (supported.length === 0) return { ...current, incentiveType }
      const active = Array.isArray(current.incentiveConfig.activeConversionTypes) ? current.incentiveConfig.activeConversionTypes : []
      const kept = active.filter((type) => supported.includes(type))
      return { ...current, incentiveType, incentiveConfig: { ...current.incentiveConfig, activeConversionTypes: kept.length > 0 ? kept : [supported[0]] } }
    })
  }

  const toggleConversionType = (type: string) =>
    updateConfig('activeConversionTypes', activeConversionTypes.includes(type) ? activeConversionTypes.filter((entry) => entry !== type) : [...activeConversionTypes, type])

  const conversionOptions = (incentiveTypeId: string) => {
    const available = conversionOptionsFor(incentiveTypeId)
    if (available.length === 0) {
      return (
        <div className="space-y-2">
          <Label>{translate('Credit Conversions For...')}</Label>
          <p className="text-sm text-muted-foreground">{translate('No conversion types available.')}</p>
        </div>
      )
    }

    return (
      <div className="space-y-2">
        <Label>{translate('Credit Conversions For...')}</Label>
        <div className="space-y-2">
          {available.map((type) => (
            <div key={type} className="flex items-center space-x-2">
              <Checkbox id={`conversion-${type}`} checked={activeConversionTypes.includes(type)} onCheckedChange={() => toggleConversionType(type)} />
              <Label htmlFor={`conversion-${type}`} className="font-normal">
                {data.conversionTypeNameById[type] || type}
              </Label>
            </div>
          ))}
        </div>
      </div>
    )
  }

  if (data.incentiveTypesLoading) return <div className="text-sm text-muted-foreground">{translate('Loading incentive types...')}</div>
  if (data.incentiveTypes.length === 0) {
    return <div className="text-sm text-muted-foreground">{translate('No incentive types available. Please check your backend configuration.')}</div>
  }

  const amountField = (id: 'payoutPerTransaction' | 'payoutPerProduct' | 'payoutPerLead') => (
    <FormField label={translate('Reward amount')} htmlFor={id} required error={getFieldError(errors, 'incentiveConfig')}>
      <AmountInput id={id} min="0" definition={payoutCurrency} value={values.incentiveConfig[id]} onChange={(stored) => updateConfig(id, stored)} />
    </FormField>
  )

  const selectedType = data.incentiveTypes.find((regType) => regType.id === values.incentiveType)

  return (
    <div className="space-y-3">
      <RadioGroup className="items-start gap-x-4 gap-y-2 xl:grid-cols-2" value={values.incentiveType} onValueChange={changeIncentiveType}>
        {data.incentiveTypes.map((regType) => (
          <div key={regType.id} className="flex items-start space-x-2">
            <RadioGroupItem value={regType.id} id={`incentive-${regType.id}`} className="mt-0.5" />
            <div className="grid gap-0.5 leading-none">
              <Label htmlFor={`incentive-${regType.id}`} className="font-normal flex items-center">
                {regType.name}
                {helpTopicByRegistryId[regType.id] && <HelpTooltip topic={helpTopicByRegistryId[regType.id]} side="right" onLearnMore={onLearnMore} />}
              </Label>
              {regType.description && <p className="text-sm text-muted-foreground">{regType.description}</p>}
            </div>
          </div>
        ))}
      </RadioGroup>

      {selectedType && (
        <FieldGrid columns={selectedType.id === 'leadFixed' ? 'three' : 'two'} className="ml-6 border-l pl-4">
          {selectedType.id === 'saleTransactionPercentage' && (
            <>
              <FormField label={translate('Percent')} htmlFor="transactionPercent" required error={getFieldError(errors, 'incentiveConfig')}>
                <Input
                  id="transactionPercent"
                  type="number"
                  min="0"
                  max="100"
                  step="0.01"
                  value={values.incentiveConfig.transactionPercent ?? ''}
                  onChange={(e) => updateConfig('transactionPercent', parseFloat(e.target.value) || 0)}
                />
              </FormField>
              {conversionOptions(selectedType.id)}
            </>
          )}
          {selectedType.id === 'saleFixedPerTransaction' && (
            <>
              {amountField('payoutPerTransaction')}
              {conversionOptions(selectedType.id)}
            </>
          )}
          {selectedType.id === 'saleFixedPerProduct' && (
            <>
              {amountField('payoutPerProduct')}
              {conversionOptions(selectedType.id)}
            </>
          )}
          {selectedType.id === 'leadFixed' && (
            <>
              {amountField('payoutPerLead')}
              <FormField
                label={translate('Lead Re-Qualification Window (Days)')}
                htmlFor="leadRequalificationDays"
                description={translate('How long before the same lead can qualify again.')}
                error={getFieldError(errors, 'incentiveConfig')}
              >
                <Input
                  id="leadRequalificationDays"
                  type="number"
                  min="0"
                  value={values.incentiveConfig.leadRequalificationDays ?? ''}
                  onChange={(e) => updateConfig('leadRequalificationDays', e.target.value ? parseInt(e.target.value) : undefined)}
                  placeholder={translate('e.g., 90')}
                />
              </FormField>
              {conversionOptions(selectedType.id)}
            </>
          )}
        </FieldGrid>
      )}
    </div>
  )
}
