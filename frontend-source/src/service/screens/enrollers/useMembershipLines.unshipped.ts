/**
 * The free plugin's stand-in for a paid edition's membership lines on the
 * collaborator page (see lite-paid-sources.json). The page still asks for
 * the line under each membership, and every card keeps its links and says
 * nothing about causes.
 */
const NO_LINES: Record<string, string> = {}

// Takes what the page passes, and reads none of it.
export const useMembershipLines: (collaboratorId?: number, collaborator?: unknown) => Record<string, string> = () => NO_LINES
