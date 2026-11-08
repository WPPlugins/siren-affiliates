import { api } from './client'
import type { RecordChainResponse, RecordChainType } from '@core/types/record-chain'

export const recordChainApi = {
  /**
   * The chain behind an engagement, conversion, obligation or transaction.
   * A collaborator session is refused, and a record in another org is not found.
   */
  get: (recordType: RecordChainType, recordId: number) =>
    api.get<RecordChainResponse>('/notes/chain', { recordType, recordId }),
}
