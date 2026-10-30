import type { ProgramStatus } from '@core/types/program'
import { useTranslation } from '@service/i18n'

const statusColors: Record<ProgramStatus, string> = {
  active: 'status-badge status-green',
  inactive: 'status-badge status-gray',
  draft: 'status-badge status-yellow',
  deleted: 'status-badge status-red',
}

/**
 * A program's status as the programs list shows it: translated label, colored badge.
 * A status this map doesn't know shows as it came, in the gray badge.
 */
export function ProgramStatusBadge({ status }: { status: ProgramStatus }) {
  const { translate } = useTranslation()

  const labels: Record<ProgramStatus, string> = {
    active: translate('Active'),
    inactive: translate('Inactive'),
    draft: translate('Draft'),
    deleted: translate('Trashed'),
  }

  return (
    <span className={statusColors[status] ?? 'status-badge status-gray'}>
      {labels[status] ?? status}
    </span>
  )
}
