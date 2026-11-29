/**
 * One sale rule as `GET /programs/sale-rules` lists it: a choice about whom a
 * sale may credit, which a program or a distributor turns on or off. Its id
 * is also the boolean field it is saved under.
 * See the architecture note on own purchases, section 2.
 */
export interface SaleRuleOption {
  id: string
  /** The rule's name in the builder. */
  name: string
  /** The sentence under the name. */
  description: string
  /** Whether a record with nothing saved has the rule on. */
  default: boolean
}

/** Each rule's value, by rule id. A rule left out reads as its default. */
export type SaleRuleValues = Record<string, boolean>
