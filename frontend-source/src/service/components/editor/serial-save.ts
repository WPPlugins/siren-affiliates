export interface SerialSaver<TValues, TResult> {
  /**
   * Asks for `values` to be saved. With nothing in flight, the save starts at
   * once. While a save is in flight, the values wait, and later calls replace
   * them (the latest values win), so they go out together in one save once
   * the one in flight settles. Resolves with the result of the save that
   * carried these values, or of a later one that replaced them. When the
   * save in flight fails, its callers and the callers whose values were
   * waiting all reject with that error, and the waiting values are dropped,
   * so nothing goes out after a failure until the caller asks again.
   */
  save: (values: TValues) => Promise<TResult>
  /** True while a save is in flight or waiting. The wizard disables Continue and its step bar then. */
  isPending: () => boolean
}

/**
 * Keeps at most one save in flight, so an older save can never land after a
 * newer one and undo it. The program wizard's step saves and "Save and finish
 * later" go through one saver per wizard session.
 */
export function createSerialSaver<TValues, TResult>(send: (values: TValues) => Promise<TResult>): SerialSaver<TValues, TResult> {
  interface Caller {
    resolve: (result: TResult) => void
    reject: (error: unknown) => void
  }

  let inFlight = false
  let waiting: { values: TValues; callers: Caller[] } | null = null

  const run = (values: TValues, callers: Caller[]) => {
    inFlight = true
    let sent: Promise<TResult>
    try {
      sent = send(values)
    } catch (error) {
      sent = Promise.reject(error)
    }

    sent.then(
      (result) => {
        callers.forEach((caller) => caller.resolve(result))
        inFlight = false
        const next = waiting
        waiting = null
        if (next) run(next.values, next.callers)
      },
      (error: unknown) => {
        const dropped = waiting?.callers ?? []
        waiting = null
        inFlight = false
        callers.forEach((caller) => caller.reject(error))
        dropped.forEach((caller) => caller.reject(error))
      },
    )
  }

  return {
    save: (values) =>
      new Promise<TResult>((resolve, reject) => {
        const caller = { resolve, reject }
        if (!inFlight) {
          run(values, [caller])
          return
        }
        waiting = { values, callers: [...(waiting?.callers ?? []), caller] }
      }),
    isPending: () => inFlight || waiting !== null,
  }
}
