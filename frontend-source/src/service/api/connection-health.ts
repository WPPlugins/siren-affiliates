/**
 * API module for connection health (GET /connection-health).
 *
 * Every hour Siren reads when each connection, a store platform's connection
 * or a connected WordPress site, last had activity. Only a connection idle
 * for more than a day is checked, at most once a day, and the result stays
 * until activity resumes. A check that could not tell is not shown.
 */

import { useEffect, useState } from 'react'
import { api } from './client'

/** ok: the check passed, just a slow day. broken: it found a fault. */
export type ConnectionCheckStatus = 'ok' | 'broken'

export interface ConnectionCheck {
  status: ConnectionCheckStatus
  /** What the check found. Null when it found nothing wrong. */
  reason: string | null
  /** ISO 8601. */
  checkedAt: string
}

export interface ConnectionOverview {
  /** 'inbound' for a store platform's connection, 'site' for a connected WordPress site. */
  kind: 'inbound' | 'site'
  /** The platform, such as 'shopify', or 'wordpress'. */
  source: string
  /** The platform's name, such as Shopify. */
  name: string
  propertyId: number | null
  propertyName: string
  /** ISO 8601. When it last had activity, or null when it never had any. */
  lastActivityAt: string | null
  /** The last check, while the connection is idle. Null when none ran, or it could not tell. */
  check: ConnectionCheck | null
}

export const connectionHealthApi = {
  list: () => api.get<{ connections: ConnectionOverview[] }>('/connection-health'),
}

/** One connection's overview, or undefined when Siren does not watch it. */
export function findConnection(
  connections: ConnectionOverview[],
  kind: ConnectionOverview['kind'],
  propertyId: number,
  source?: string
): ConnectionOverview | undefined {
  return connections.find(
    (connection) =>
      connection.kind === kind && connection.propertyId === propertyId && (source === undefined || connection.source === source)
  )
}

/**
 * The org's connections, read once. Null while they load, and empty when
 * they cannot be read, so a screen shows nothing rather than an error for a
 * status line.
 */
export function useConnectionHealth(): ConnectionOverview[] | null {
  const [connections, setConnections] = useState<ConnectionOverview[] | null>(null)

  useEffect(() => {
    let cancelled = false

    connectionHealthApi
      .list()
      .then((response) => {
        if (!cancelled) setConnections(Array.isArray(response.connections) ? response.connections : [])
      })
      .catch(() => {
        if (!cancelled) setConnections([])
      })

    return () => {
      cancelled = true
    }
  }, [])

  return connections
}
