import { api } from './client'

export interface DocumentationContent {
  id?: number
  slug: string
  title: string
  markdown: string
  excerpt?: string
  updatedAt?: string
  videoEmbedHtml?: string
}

/**
 * API client for documentation content.
 */
export const docsApi = {
  getBySlug: (slug: string) =>
    api.get<DocumentationContent>('/docs', { slug }),
}
