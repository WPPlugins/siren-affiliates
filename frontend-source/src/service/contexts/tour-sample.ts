import { createContext, useContext } from 'react'

/**
 * Example records the product tour shows on a page whose list is empty, so a
 * new merchant can see what the page looks like in use. The tour provides
 * them only while it is on that page. Everywhere else, including the
 * WordPress plugin, nothing provides them and every screen shows its own
 * records as before.
 *
 * Example records never reach the API or a store. A screen reads them
 * through {@see useTourSample} and draws them, marked as examples, in
 * place of its empty list.
 */
export type TourSamples = Readonly<Record<string, unknown>>

export const TourSampleContext = createContext<TourSamples | null>(null)

/** The tour's example records for this kind of list, or null when the tour offers none here. */
export function useTourSample<T>(key: string | undefined): T | null {
  const samples = useContext(TourSampleContext)
  if (!key || !samples || !(key in samples)) return null

  return samples[key] as T
}

/** What every list of example records says, on screen and to screen readers. */
export const TOUR_SAMPLE_NOTICE = "Example data for the tour. It isn't in your account and disappears when the tour moves on."
