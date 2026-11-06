import { useMemo } from 'react'
import { CsvImport, type CsvImportProps } from '../../csv-import'

export interface CollaboratorImportProps extends Omit<CsvImportProps, 'type' | 'presetChoices' | 'listPath'> {
  /** Programs ticked for everyone to start with, such as the program the wizard set up. */
  presetProgramIds?: number[]
}

/**
 * The shared CSV import with its type set to collaborators, so it skips the
 * question of what the file holds.
 */
export function CollaboratorImport({ presetProgramIds, ...props }: CollaboratorImportProps) {
  const preset = useMemo(() => (presetProgramIds ? { programIds: presetProgramIds } : undefined), [presetProgramIds])
  return <CsvImport type="collaborators" presetChoices={preset} {...props} />
}
