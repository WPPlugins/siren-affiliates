/* eslint-disable react-refresh/only-export-components -- the edition slot exports the field and its save helpers */
import type { ReactNode } from 'react'
import type { ProgramGroupChoice, ProgramGroupFieldProps, ProgramGroupSaved } from './ProgramGroupField'

const store = {
  create: async () => ({ id: 0 }),
  change: async () => true,
  remove: async () => undefined,
}

/** The free plugin has no program groups and draws no field. */
export function ProgramGroupField(props: ProgramGroupFieldProps): ReactNode {
  void props
  return null
}

/** The free plugin never calls the group routes. */
export function useProgramGroupStore(): { store: typeof store; dialog: ReactNode } {
  return { store, dialog: null }
}

/** The free plugin saves the program alone. */
export async function saveProgramWithProgramGroup<T>(
  choice: ProgramGroupChoice,
  _store: typeof store,
  saveProgram: (recordId: number | null) => Promise<T>,
  ownerIdOf: (result: T) => number,
): Promise<ProgramGroupSaved<T>> {
  void ownerIdOf
  const recordId = choice.kind === 'picked' || choice.kind === 'change' ? choice.id : null
  return { result: await saveProgram(recordId), recordId, write: 'none' }
}

export type { ProgramGroupChoice, ProgramGroupDraft, ProgramGroupFieldProps, ProgramGroupOwner, ProgramGroupSaved } from './ProgramGroupField'
