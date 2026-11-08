import type { CodeBlockTab } from '@service/components/ui/code-block'
import type { TriggerEventRoute } from '@core/types/trigger-event'

/**
 * The code samples for a route this edition really serves. Only Pro and Siren
 * Cloud reach here, under a build flag, so no other edition's bundle holds them.
 * The SDKs take an API key, and only Siren Cloud has those.
 */
const CLOUD_API_ROOT = 'https://api.sirenaffiliates.com/siren/v1'
const KEY_PLACEHOLDER = 'YOUR_API_KEY'

function pythonValue(value: unknown): string {
  if (value === null) return 'None'
  if (value === true) return 'True'
  if (value === false) return 'False'
  if (Array.isArray(value)) return `[${value.map(pythonValue).join(', ')}]`
  if (typeof value === 'object') {
    return `{${Object.entries(value as Record<string, unknown>).map(([key, item]) => `${JSON.stringify(key)}: ${pythonValue(item)}`).join(', ')}}`
  }
  return JSON.stringify(value)
}

function phpValue(value: unknown): string {
  if (value === null) return 'null'
  if (typeof value === 'string') return `'${value.replace(/'/g, "\\'")}'`
  if (Array.isArray(value)) return `[${value.map(phpValue).join(', ')}]`
  if (typeof value === 'object') {
    return `[${Object.entries(value as Record<string, unknown>).map(([key, item]) => `'${key}' => ${phpValue(item)}`).join(', ')}]`
  }
  return String(value)
}

export function cloudSamples(route: TriggerEventRoute): CodeBlockTab[] {
  const body = JSON.stringify(route.payload ?? {})
  const slug = route.slug ?? ''

  return [
    {
      label: 'cURL',
      language: 'bash',
      code: `curl -X POST ${CLOUD_API_ROOT}/event/${slug} \\
  -H "Authorization: Bearer ${KEY_PLACEHOLDER}" \\
  -H "Content-Type: application/json" \\
  -d '${body}'
`,
    },
    {
      label: 'Node.js',
      language: 'javascript',
      code: `import { Siren } from '@novatorius/siren'

const siren = new Siren({ apiKey: '${KEY_PLACEHOLDER}' })

await siren.events.ingest('${slug}', ${body})
`,
    },
    {
      label: 'Python',
      language: 'python',
      code: `import siren

client = siren.Siren(api_key="${KEY_PLACEHOLDER}")

client.events.ingest("${slug}", ${pythonValue(route.payload ?? {})})
`,
    },
    {
      label: 'PHP',
      language: 'php',
      code: `<?php
use Siren\\Sdk\\Siren;

$siren = new Siren(['apiKey' => '${KEY_PLACEHOLDER}']);

$siren->events->ingest('${slug}', ${phpValue(route.payload ?? {})});
`,
    },
  ]
}

/** WordPress has no API keys. A server signs in with an application password. */
export function proSample(route: TriggerEventRoute, origin: string): { code: string; language: 'bash' | 'javascript' } {
  const body = JSON.stringify(route.payload ?? {})

  if (route.kind === 'browser') {
    return {
      language: 'javascript',
      code: `const res = await fetch("${origin}/wp-json/siren/v1/track/visit", {
  method: "POST",
  headers: {
    "Content-Type": "application/json",
    ...(storedId ? { "X-Siren-OID": storedId } : {}),
  },
  body: JSON.stringify(${body}),
});
const opportunityId = res.headers.get("X-Siren-OID");
`,
    }
  }

  return {
    language: 'bash',
    code: `curl -X POST ${origin}/wp-json/siren/v1/event/${route.slug ?? ''} \\
  -u "your-username:your application password" \\
  -H "Content-Type: application/json" \\
  -d '${body}'
`,
  }
}
