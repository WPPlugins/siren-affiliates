import type { ReactNode } from 'react'
import type { StaticFlowEdge, StaticFlowNode } from '@service/components/flow-graph'

/** The part of an editor's form a card scrolls to. */
export interface EditorFlowSection {
  id: string
  /** The section's name, for a screen reader. */
  name: string
}

export interface EditorFlowCard {
  id: string
  /** The small line above the value, such as "Sharing". */
  eyebrow?: ReactNode
  value?: ReactNode
  /** The smaller line under the value. */
  note?: ReactNode
  /** Reads the card as still needing an answer. The chart's footer says what. */
  unanswered?: boolean
  /** The form saves without an answer here, so the card is never marked as needing one. */
  optional?: boolean
  /** Names a card that stands for the items it doesn't draw. */
  more?: string[]
  section?: EditorFlowSection
}

/** The most cards that sit side by side at 288 pixels with room for their words. A longer split stacks. */
const ACROSS = 2

/**
 * Builds a chart one row at a time. Every open line merges into a `step` and
 * splits across a `fan`, so a chart says only what its form says and the lines
 * follow from that.
 */
export class EditorFlow {
  readonly nodes: Array<StaticFlowNode<EditorFlowCard>> = []
  readonly edges: StaticFlowEdge[] = []
  private tails: string[] = []
  private phase = 0
  /** Whether a card above still needs an answer. Nothing flows past it yet, so every line from there on recedes. */
  private waiting = false

  private link(from: string, to: string, quiet = false) {
    this.edges.push({ from, to, quiet: quiet || this.waiting })
  }

  private add(card: EditorFlowCard, phase: number, shape: Pick<StaticFlowNode<EditorFlowCard>, 'spans' | 'plain' | 'dashed' | 'stack'>) {
    this.waiting = this.waiting || Boolean(card.unanswered)
    this.nodes.push({ id: card.id, phase, data: card, ...shape })
  }

  /** One card across the whole chart. */
  step(card: EditorFlowCard): this {
    this.add(card, this.phase, { spans: true })
    this.tails.forEach((from) => this.link(from, card.id))
    this.tails = [card.id]
    this.phase += 1

    return this
  }

  /**
   * The cards a step splits into, under a line that names them. One card is no
   * split, so it takes the line as its own eyebrow and the chart's whole width.
   */
  fan(id: string, caption: string, cards: EditorFlowCard[]): this {
    if (cards.length === 1) return this.step({ eyebrow: caption, ...cards[0] })

    this.add({ id, eyebrow: caption }, this.phase, { spans: true, plain: true })
    this.tails.forEach((from) => this.link(from, id))
    this.phase += 1

    cards.forEach((card) => {
      this.add(card, this.phase, { stack: cards.length > ACROSS ? `${id}-stack` : undefined })
      this.link(id, card.id)
    })

    this.phase += 1
    this.tails = cards.map((card) => card.id)

    return this
  }

  /** A line naming what comes next, with no card round it. Every open line merges into it. */
  caption(id: string, eyebrow: string): this {
    this.add({ id, eyebrow }, this.phase, { spans: true, plain: true })
    this.tails.forEach((from) => this.link(from, id))
    this.tails = [id]
    this.phase += 1

    return this
  }

  /** The card the flow carries on through, beside a dashed card where a branch stops. */
  branch(card: EditorFlowCard, stop: EditorFlowCard): this {
    this.add(card, this.phase, {})
    this.add(stop, this.phase, { dashed: true })
    this.tails.forEach((from) => {
      this.link(from, card.id)
      this.link(from, stop.id, true)
    })
    this.tails = [card.id]
    this.phase += 1

    return this
  }
}

/**
 * Trims a long list to what fits: the first few, and one card naming the rest.
 * A card that still needs an answer never folds, so it always shows and can
 * take focus, even past the limit.
 */
export function foldCards(cards: EditorFlowCard[], limit: number, more: (count: number) => EditorFlowCard): EditorFlowCard[] {
  if (cards.length <= limit) return cards

  const needs = (card: EditorFlowCard) => Boolean(card.unanswered) && !card.optional
  const kept = new Set(cards.filter(needs))
  for (const card of cards) {
    if (kept.size >= limit - 1) break
    kept.add(card)
  }

  const rest = cards.filter((card) => !kept.has(card))
  if (rest.length === 0) return cards

  return [...cards.filter((card) => kept.has(card)), { ...more(rest.length), more: rest.map((card) => String(card.value)) }]
}
