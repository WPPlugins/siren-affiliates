/**
 * API module for the Reporting API.
 *
 * Provides a flexible analytics interface for querying aggregated data
 * across various entities (obligations, engagements, etc.).
 */

import { api } from './client'
import type { ReportingQuery, ReportingResponse } from '@core/types/reporting'

export const reportingApi = {
  /**
   * Execute a reporting query.
   *
   * @param query The query to execute
   * @returns The query results with metadata
   */
  query: (query: ReportingQuery) =>
    api.post<ReportingResponse>('/reporting/query', query),
}
