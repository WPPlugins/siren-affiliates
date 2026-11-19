import { fill, useTranslation } from '@service/i18n'
import type { ProgramGroupSorter } from '@core/types/program-group'
import { EditorFlow, foldCards, type EditorFlowSection } from './editor-flow'
import { EditorFlowChart, EditorFlowSummary } from './EditorFlowChart'

interface ProgramGroupFlowDiagramProps {
  /** Selected sorter type */
  sorterType: ProgramGroupSorter
  /** Number of programs in the group */
  programCount: number
  /** Program names (optional, for display) */
  programNames?: string[]
  /** Scrolls the form to a section when its card is clicked */
  onStepClick?: (sectionId: string) => void
  /** The section of the form in view */
  activeSection?: string | null
  /** Optional className */
  className?: string
}

// Friendly labels for sorter types
const sorterLabels: Record<ProgramGroupSorter, string> = {
  newestBindingWins: 'the most recent engagement',
  oldestBindingWins: 'the earliest engagement',
}

/** How many programs the chart draws before naming the rest in one card. */
const MAX_PROGRAMS = 6

/**
 * How a program group handles a sale: the group's programs merge into its sorter,
 * and the sorter splits them into one program that pays and the rest that don't.
 */
export function ProgramGroupFlowDiagram({
  sorterType,
  programCount,
  programNames = [],
  onStepClick,
  activeSection,
  className,
}: ProgramGroupFlowDiagramProps) {
  const { translate, translatePlural } = useTranslation()
  const hasPrograms = programCount > 0
  
  const programsSection: EditorFlowSection = { id: 'programs', name: translate('Programs') }
  const structureSection: EditorFlowSection = { id: 'program-group-structure', name: translate('Program Group Structure') }

  // Names stand for programs only when there's one for each. Otherwise the chart counts them,
  // so it never invents a name while they load, or for a program the list leaves out.
  const programs =
    programNames.length === programCount
      ? programNames.map((name, index) => ({ id: `program-${index}`, value: name, section: programsSection }))
      : [{ id: 'program-count', value: fill(translatePlural('{count} program', '{count} programs', programCount), { count: programCount }), section: programsSection }]

  const flow = new EditorFlow()

  if (hasPrograms) {
    flow.fan(
      'programs',
      translate('Customer engages with'),
      foldCards(programs, MAX_PROGRAMS, (count) => ({
        id: 'program-more',
        value: fill(translate('and {count} more'), { count }),
        section: programsSection,
      })),
    )
  } else {
    flow.step({
      id: 'programs',
      eyebrow: translate('Customer engages with'),
      value: translate('Select programs'),
      unanswered: true,
      section: programsSection,
    })
  }

  flow.step({
    id: 'sorter',
    eyebrow: translate('Group selects one program based on'),
    value: translate(sorterLabels[sorterType]),
    note: `(${translate('prevents double payouts')})`,
    section: structureSection,
  })

  const winner = {
    id: 'winner',
    eyebrow: translate('The winner'),
    value: translate('pays commission'),
  }

  if (programCount > 1) {
    flow.branch(winner, { id: 'others', eyebrow: translate('The other programs'), value: translate('pay nothing for this conversion') })
  } else {
    flow.step(winner)
  }

  return (
    <EditorFlowChart
      title={translate('How this group works')}
      flow={flow}
      onStepClick={onStepClick}
      activeSection={activeSection}
      className={className}
      footer={!hasPrograms && <EditorFlowSummary>{translate('Select at least one program to activate this group.')}</EditorFlowSummary>}
    />
  )
}
