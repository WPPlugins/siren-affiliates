import { usePlatform } from '@service/contexts/platform'
import type { RecordCapability } from '@core/types/store-records'

/**
 * The current member's capability for one kind of store record, such as
 * `coupon`, as the platform received it at boot. Undefined when the server
 * didn't mention the kind, which hides its screens.
 */
export function useRecordCapability(kind: string): RecordCapability | undefined {
  // A screen test may stand in a platform with no capabilities at all.
  return usePlatform().capabilities?.records?.[kind]
}
