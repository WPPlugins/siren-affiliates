/**
 * Shapes the program and distributor editors share.
 *
 * Both editors are built from the same section cards, option cards and
 * line item filter controls. See docs/architecture/editor-redesign.md.
 *
 * Every string the editors show goes through the translation functions, so
 * WordPress shows them in the site's language. Components read them with
 * `useTranslation()`. Plain helpers, such as the section lists and the card
 * summaries, take them as an `EditorTranslation` argument, as `getSplitLabel`
 * takes `translate`. A sentence with values in it is one template, filled
 * after translating: `fill(translate('{name} and {last}'), {...})` with
 * `fill` from the events labels. A sentence whose words change with a count
 * goes through `translatePlural(singular, plural, count)` first.
 */

import type { TranslationFunctions } from '@service/i18n'
import { fill } from '@service/i18n/text'

/** The translation functions the plain editor helpers take, as `useTranslation()` returns them. */
export type EditorTranslation = Pick<TranslationFunctions, 'translate' | 'translatePlural'>

/** Line item filters as the program and distributor editors hold and send them. */
export interface LineItemFilterValues {
  /** Products only, subscriptions only, or both. Empty means both. */
  withTypes: Array<'products' | 'subscriptions'>
  /** A line counts when its SKU is any of these. */
  withSkus: string[]
  /** A line counts when it is in every one of these categories, by category slug. */
  inCategories: string[]
  /** A line counts only when the collaborator owns its product. */
  collaboratorOwned: boolean
}

/** A distributor holds the same filter values as a program, ownership included. */
export type DistributorLineItemFilterValues = LineItemFilterValues

/** A section card's key, unique within one editor. */
export type SectionKey = string

/** One section of an editor, used both as an edit card and as a create step. */
export interface EditorSection<K extends SectionKey = SectionKey> {
  key: K
  /** The plain-language title, such as "Who gets the credit". */
  title: string
  /** The app's technical term, shown as secondary text, such as "Attribution model". */
  technicalTerm?: string
  /** The short name in the create step bar, such as "Credit". */
  stepLabel: string
  /** The plan the whole section needs, such as 'plus', when one does. */
  plan?: 'essentials' | 'plus' | 'pro'
}

/** One short fact on a closed card, such as "US dollars" under the label "Currency". */
export interface SectionChip {
  text: string
  /** A quiet word before the value, such as "Currency". */
  label?: string
  /** A setting left at its default, or a fact that is off, so it reads quieter. */
  muted?: boolean
  /** A status badge colour. Everything else is neutral. */
  tone?: 'positive' | 'warning'
  /** The key of the setting it shows, so a screen can leave one out whatever its label reads. */
  setting?: string
}

/**
 * What a closed card shows in place of a sentence: the setting itself as a
 * headline, then one chip per supporting fact. `prominence` sets how loud the
 * headline is, so what a person earns outweighs how a link expires.
 */
export interface SectionFacts {
  headline: string
  /** The headline is a default or an empty setting, so it reads quieter. */
  muted?: boolean
  chips: SectionChip[]
  prominence: 'high' | 'medium' | 'low'
}

/**
 * Keeps the first `max` chips and ends with a "+N more" chip when some are
 * left out. One more than `max` shows in full, since "+1 more" saves nothing.
 */
export function limitChips(chips: SectionChip[], max: number, { translatePlural }: EditorTranslation): SectionChip[] {
  if (chips.length <= max + 1) return chips
  const rest = chips.length - max

  return [...chips.slice(0, max), { text: fill(translatePlural('+{count} more', '+{count} more', rest), { count: rest }), muted: true }]
}
