/**
 * The free plugin's stand-in for a paid edition's history on the
 * collaborator page (see lite-paid-sources.json). The page still asks for
 * both pieces, and these show nothing and read nothing.
 */

/** The quiet line under a membership. */
export function MembershipCauseLine(): null {
  return null
}

/** The lines the Activity drawer also reads: none, so it reads only the notes. Takes what the page passes, and reads none of it. */
export const useEnrollerActivityReader: (collaboratorId?: number) => undefined = () => undefined
