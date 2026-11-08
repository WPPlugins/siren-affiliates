import { useEffect, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'
import type { FilterItem } from '@service/components/data-table/FilterContextBanner'
import { usePlatform } from '@service/contexts/platform'
import { useRegistryStore } from '@service/stores/registries'

const DAY = /^\d{4}-\d{2}-\d{2}$/
/** How many people a set's address holds. */
export const SET_CAP = 100

const dateOf = (iso: string) => new Date(`${iso}T00:00:00Z`)
const shortDay = (iso: string) => dateOf(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' })
const fullDay = (iso: string) => `${shortDay(iso)}, ${dateOf(iso).getUTCFullYear()}`

/** A span of days in words, as a banner says it: "Oct 1 to Oct 31, 2026". */
export function dayRangeWords(from: string, to: string): string {
  if (from === to) return fullDay(from)
  return dateOf(from).getUTCFullYear() === dateOf(to).getUTCFullYear() ? `${shortDay(from)} to ${fullDay(to)}` : `${fullDay(from)} to ${fullDay(to)}`
}

/** The ids a set's address names, each once, up to the cap. */
export function parseSetIds(raw: string | null): number[] {
  if (!raw) return []
  const ids = raw.split(',').map((part) => Number(part.trim())).filter((id) => Number.isInteger(id) && id > 0)
  return [...new Set(ids)].slice(0, SET_CAP)
}

/** A number's own rule for what it counts, so the list it opens holds the same records. */
const RULES: Record<string, { label: string; word: string }> = {
  attributed: { label: 'Sales', word: 'Attributed' },
  counted: { label: 'Sales', word: 'Counted in revenue' },
  earned: { label: 'Rewards', word: 'Earned' },
  noTest: { label: 'Test sales', word: 'Left out' },
}

const OWN_PARAMS = ['from', 'to', 'currency', ...Object.keys(RULES)]

/**
 * What a link from a number on an analytics screen narrows a live list by: a
 * span of days and a currency. Only a platform with analytics reads them, so a
 * list everywhere else behaves as if they weren't there.
 */
export function useAnalyticsListFilter() {
  const { extensions } = usePlatform()
  const on = !!extensions?.analyticsButton
  const [searchParams, setSearchParams] = useSearchParams()
  const currencies = useRegistryStore((s) => s.currencies)
  const ensureCurrencies = useRegistryStore((s) => s.ensureCurrencies)

  const rawFrom = searchParams.get('from')
  const rawTo = searchParams.get('to')
  const from = on && rawFrom && DAY.test(rawFrom) ? rawFrom : undefined
  const to = on && rawTo && DAY.test(rawTo) ? rawTo : undefined
  const currency = (on && searchParams.get('currency')) || undefined
  const ruleOn = (name: string) => (on && searchParams.get(name) === '1' ? 1 : undefined)
  const attributed = ruleOn('attributed')
  const counted = ruleOn('counted')
  const earned = ruleOn('earned')
  const noTest = ruleOn('noTest')

  useEffect(() => {
    if (currency) ensureCurrencies()
  }, [currency, ensureCurrencies])

  const items = useMemo<FilterItem[]>(() => {
    const drop = (names: string[]) => () => {
      const next = new URLSearchParams(searchParams)
      names.forEach((name) => next.delete(name))
      setSearchParams(next)
    }
    return [
      ...(from && to ? [{ key: 'date', label: 'Date', value: `${from}-${to}`, displayValue: dayRangeWords(from, to), onRemove: drop(['from', 'to']) }] : []),
      ...(currency
        ? [{ key: 'currency', label: 'Currency', value: currency, displayValue: currencies.find((c) => c.code === currency)?.name ?? currency, onRemove: drop(['currency']) }]
        : []),
      ...Object.entries({ attributed, counted, earned, noTest }).flatMap(([name, value]) =>
        value ? [{ key: name, label: RULES[name].label, value: '1', displayValue: RULES[name].word, onRemove: drop([name]) }] : []),
    ]
  }, [from, to, currency, attributed, counted, earned, noTest, currencies, searchParams, setSearchParams])

  return {
    /** Whether this platform reads these filters at all. */
    on,
    params: { from, to, currency, attributed, counted, earned, noTest },
    items,
    /** Takes these filters off an address a screen is about to write. */
    removeFrom: (params: URLSearchParams) => OWN_PARAMS.forEach((name) => params.delete(name)),
  }
}
