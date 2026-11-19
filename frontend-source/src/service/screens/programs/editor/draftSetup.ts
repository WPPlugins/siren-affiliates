import type { IncentiveConfig, Program } from '@core/types/program'
import { incentiveConfigAsNumbers } from '@core/utils/money'
import { programEditorValuesFromProgram } from './programEditorValues'
import { sectionsDone } from './programWizard'

/**
 * An incentive config as numbers. A read answers every amount as stored
 * config text, such as "3000" or "12", and the wizard's steps count a field
 * as set only when it is a number.
 */
export function incentiveConfigWithNumbers(config: IncentiveConfig): IncentiveConfig {
  const read = incentiveConfigAsNumbers(config)
  const asNumber = (value: unknown) => (typeof value === 'string' && value.trim() !== '' && Number.isFinite(Number(value)) ? Number(value) : value)

  return {
    ...read,
    ...(read.transactionPercent !== undefined ? { transactionPercent: asNumber(read.transactionPercent) as number } : {}),
    ...(read.leadRequalificationDays !== undefined ? { leadRequalificationDays: asNumber(read.leadRequalificationDays) as number } : {}),
  }
}

/**
 * How far a draft's setup has come, for the programs list row and the view
 * screen.
 */
export function draftSetupProgress(program: Program): { done: number; total: number } {
  const stored = program.incentiveCalculation || program.incentiveConfig || {}

  return sectionsDone(programEditorValuesFromProgram({ ...program, incentiveConfig: incentiveConfigWithNumbers(stored) }))
}
