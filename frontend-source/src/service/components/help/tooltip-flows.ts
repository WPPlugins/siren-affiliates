import type { EditorTranslation } from '@service/components/editor/types'
import { EditorFlow } from './editor-flow'
import type { HelpTopic } from './help-content'

/**
 * The help tooltips that show a small flowchart, and the fixed example each
 * one draws. A picture earns its place where the words describe who among
 * several collaborators gets a reward, so the charts cover the program's
 * attribution models and the distributor's pool splits. Every example uses
 * the same two collaborators, Maya and Theo, so one chart reads against the
 * next. The chart is EditorFlowChart, the one the editors draw beside their
 * forms, built from these flows.
 */
export const TOOLTIP_FLOW_TOPICS = [
  'newest-engagement-wins',
  'oldest-engagement-wins',
  'every-engagement-wins',
  'evenly-shared-pool',
  'performance-shared-pool',
  'top-score-wins',
  'distributor-pool-equal',
  'distributor-pool-performance',
  'distributor-pool-top-score',
] as const satisfies readonly HelpTopic[]

type TooltipFlowTopic = (typeof TOOLTIP_FLOW_TOPICS)[number]

const hasFlow = (topic: HelpTopic): topic is TooltipFlowTopic => (TOOLTIP_FLOW_TOPICS as readonly HelpTopic[]).includes(topic)

/** Maya's link, then Theo's coupon, then a sale. With points, Maya holds more. */
function twoTouchesThenSale(flow: EditorFlow, { translate }: EditorTranslation, withPoints: boolean): EditorFlow {
  return flow
    .fan('touches', translate('A customer'), [
      { id: 'maya', eyebrow: translate('First'), value: translate("uses Maya's link"), note: withPoints ? translate('30 points') : undefined },
      { id: 'theo', eyebrow: translate('Later'), value: translate("uses Theo's coupon"), note: withPoints ? translate('10 points') : undefined },
    ])
    .step({ id: 'sale', eyebrow: translate('And then'), value: translate('buys, earning a $10 reward') })
}

/** Maya and Theo each scored this period. */
function twoScores(flow: EditorFlow, { translate }: EditorTranslation): EditorFlow {
  return flow
    .fan('scores', translate('Points this period'), [
      { id: 'maya', value: translate('Maya'), note: translate('30 points') },
      { id: 'theo', value: translate('Theo'), note: translate('10 points') },
    ])
    .step({ id: 'pool', eyebrow: translate('On the scheduled day'), value: translate('a $100 pool') })
}

/**
 * The example flow for a tooltip topic, or null for a topic whose words say
 * enough on their own. Every string goes through `translate` whole.
 */
export function tooltipFlow(topic: HelpTopic, i18n: EditorTranslation): EditorFlow | null {
  if (!hasFlow(topic)) return null

  const { translate } = i18n
  const flow = new EditorFlow()

  switch (topic) {
    case 'newest-engagement-wins':
      return twoTouchesThenSale(flow, i18n, false).branch(
        { id: 'winner', eyebrow: translate('The reward goes to'), value: translate('Theo, the last one') },
        { id: 'other', eyebrow: translate('Maya'), value: translate('earns nothing here') },
      )
    case 'oldest-engagement-wins':
      return twoTouchesThenSale(flow, i18n, false).branch(
        { id: 'winner', eyebrow: translate('The reward goes to'), value: translate('Maya, the first one') },
        { id: 'other', eyebrow: translate('Theo'), value: translate('earns nothing here') },
      )
    case 'every-engagement-wins':
      return twoTouchesThenSale(flow, i18n, false).fan('payees', translate('Each earns the full reward, $20 in all'), [
        { id: 'maya-reward', value: translate('Maya'), note: translate('$10') },
        { id: 'theo-reward', value: translate('Theo'), note: translate('$10') },
      ])
    case 'evenly-shared-pool':
      return twoTouchesThenSale(flow, i18n, false).fan('payees', translate('Split evenly'), [
        { id: 'maya-reward', value: translate('Maya'), note: translate('$5') },
        { id: 'theo-reward', value: translate('Theo'), note: translate('$5') },
      ])
    case 'performance-shared-pool':
      return twoTouchesThenSale(flow, i18n, true).fan('payees', translate('Split by points'), [
        { id: 'maya-reward', value: translate('Maya'), note: translate('$7.50') },
        { id: 'theo-reward', value: translate('Theo'), note: translate('$2.50') },
      ])
    case 'top-score-wins':
      return twoTouchesThenSale(flow, i18n, true).branch(
        { id: 'winner', eyebrow: translate('The reward goes to'), value: translate('Maya, with the most points') },
        { id: 'other', eyebrow: translate('Theo'), value: translate('earns nothing here') },
      )
    case 'distributor-pool-equal':
      return twoScores(flow, i18n).fan('shares', translate('Split equally'), [
        { id: 'maya-share', value: translate('Maya'), note: translate('$50') },
        { id: 'theo-share', value: translate('Theo'), note: translate('$50') },
      ])
    case 'distributor-pool-performance':
      return twoScores(flow, i18n).fan('shares', translate('Split by points'), [
        { id: 'maya-share', value: translate('Maya'), note: translate('$75') },
        { id: 'theo-share', value: translate('Theo'), note: translate('$25') },
      ])
    case 'distributor-pool-top-score':
      return twoScores(flow, i18n).branch(
        { id: 'winner', eyebrow: translate('The whole pool goes to'), value: translate('Maya, with the most points') },
        { id: 'other', eyebrow: translate('Theo'), value: translate('gets no share') },
      )
  }
}
