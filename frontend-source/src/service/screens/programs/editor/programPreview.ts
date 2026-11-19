import type { PreviewProgram } from '@service/components/event-chart'
import type { ProgramEditorValues } from './programEditorValues'

/**
 * The unsaved program as the event chart would draw it. The program's
 * collaborator count is the direct picks, and a group binding counts as enrolled
 * through the group. Engagement types are the enabled ones, as
 * `{ type, calculationType, calculationArgs }` rows. Status is ignored, since
 * the preview draws it as live.
 */
export function previewProgramFromValues(values: ProgramEditorValues, programId: number | null): PreviewProgram {
  const grouped = values.earners.mode === 'group'

  return {
    replacesId: programId,
    name: values.name,
    collaboratorCount: grouped ? 0 : values.earners.collaboratorIds.length,
    collaboratorGroupId: grouped ? values.earners.collaboratorGroupId : null,
    programGroupId: values.programGroupId,
    engagementTypes: Object.entries(values.engagementTypes)
      .filter(([, engagement]) => engagement.enabled)
      .map(([type, engagement]) => ({ type, calculationType: engagement.calculationType, calculationArgs: engagement.calculationArgs })),
    incentiveType: values.incentiveType,
    incentiveConfig: values.incentiveConfig,
    units: values.units,
  }
}
