import { useConnectionHealth, findConnection } from '@service/api/connection-health'
import type { ConnectionCheckStatus, ConnectionOverview } from '@service/api/connection-health'

const CHECK_BADGES: Record<ConnectionCheckStatus, { label: string; className: string }> = {
  ok: { label: 'Checked and working', className: 'status-badge status-green' },
  broken: { label: 'Not working', className: 'status-badge status-red' },
}

function when(iso: string): string {
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso

  return date.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
}

interface ConnectionHealthStatusProps {
  kind: ConnectionOverview['kind']
  propertyId: number
  /** The platform, for a store platform's connection. */
  source?: string
}

/**
 * When a connection last had activity, and what its last check found when
 * one ran and could tell. Siren checks a connection only after a day without
 * activity.
 * Draws nothing while it loads, or for a connection Siren does not watch.
 */
export function ConnectionHealthStatus({ kind, propertyId, source }: ConnectionHealthStatusProps) {
  const connections = useConnectionHealth()
  const connection = connections === null ? undefined : findConnection(connections, kind, propertyId, source)

  if (!connection) return null

  return <ConnectionHealthLine connection={connection} />
}

/** One connection's last activity and check. */
export function ConnectionHealthLine({ connection }: { connection: ConnectionOverview }) {
  const { lastActivityAt, check } = connection
  const badge = check ? (CHECK_BADGES[check.status]) : null

  return (
    <div className="space-y-1 text-sm" data-testid="connection-health">
      <p>{lastActivityAt ? `Last activity ${when(lastActivityAt)}` : 'No activity yet'}</p>
      {check && badge && (
        <>
          <p className="flex flex-wrap items-center gap-2">
            <span className={badge.className}>{badge.label}</span>
            <span className="text-muted-foreground">Checked {when(check.checkedAt)}</span>
          </p>
          {check.reason && <p>{check.reason}</p>}
        </>
      )}
    </div>
  )
}
