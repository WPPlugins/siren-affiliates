/**
 * What to call a collaborator, for whoever reads it.
 *
 * A collaborator's full name is optional. Someone invited by email, or added
 * to a chain with only an address, has none until they fill it in. Every
 * screen that prints a collaborator asks this helper, so each one falls back
 * the same way the server does (CollaboratorDisplayName).
 *
 * - `merchant`: the merchant's screens show the email, then the number.
 * - `collaborator`: the collaborator reading about themselves sees "Collaborator".
 * - `greeting`: a greeting to the collaborator says "there", as in "Hi there".
 * - `peer`: another collaborator sees "a collaborator", never the email.
 *
 * A name that is set always wins.
 */
export type CollaboratorNameAudience = 'merchant' | 'collaborator' | 'greeting' | 'peer'

export interface NamedCollaborator {
  id?: number | null
  fullName?: string | null
  email?: string | null
}

export function collaboratorDisplayName(
  collaborator: NamedCollaborator | null | undefined,
  audience: CollaboratorNameAudience = 'merchant',
): string {
  const name = (collaborator?.fullName ?? '').trim()
  if (name !== '') {
    return name
  }

  switch (audience) {
    case 'merchant': {
      const email = (collaborator?.email ?? '').trim()
      if (email !== '') {
        return email
      }
      const id = collaborator?.id
      return typeof id === 'number' && id > 0 ? `Collaborator #${id}` : 'Collaborator'
    }
    case 'collaborator':
      return 'Collaborator'
    case 'greeting':
      return 'there'
    default:
      return 'a collaborator'
  }
}
