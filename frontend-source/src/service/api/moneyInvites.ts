import { api } from './client'
import { unshipped } from './unshipped'

/**
 * How many people a save would email an account invite, read before the
 * save so the editor can ask first. Those are the collaborators it would
 * start paying money who have no Siren account yet. Every route answers `{count, more}`. `more` is
 * true when the server stopped counting at its limit, and the dialog then
 * says "more than".
 *
 * - `POST /programs/money-invites` with the draft's `programId` (absent for a
 *   new program), `units`, `status`, `collaboratorGroupId` and
 *   `collaboratorIds`.
 * - `POST /distributors/money-invites`, the same for a distributor.
 * - `POST /collaborator-groups/{id}/money-invites` with the `collaboratorIds`
 *   about to join.
 *
 * Each is a read: it writes nothing and sends nothing.
 *
 * Packet pkt/money-preview-routes. See docs/architecture/portal-money-orgs.md.
 */
export interface MoneyInviteCount {
  count: number
  more: boolean
}

export interface MoneyInviteDraft {
  programId?: number
  distributorId?: number
  units: string
  status: string
  collaboratorGroupId: number | null
  collaboratorIds: number[]
}

const shippedDistributorMoneyInvitesApi = {
  forDistributor: (draft: MoneyInviteDraft) => api.post<MoneyInviteCount>('/distributors/money-invites', draft),
}

const shippedGroupMoneyInvitesApi = {
  forGroupMembers: (groupId: number, collaboratorIds: number[]) =>
    api.post<MoneyInviteCount>(`/collaborator-groups/${groupId}/money-invites`, { collaboratorIds }),
}

/**
 * The distributor and group routes belong to the editions that ship
 * distributors and collaborator groups. Each compiles to a stand-in elsewhere,
 * so the free plugin's bundle holds no paid route path. See {@link unshipped}.
 */
const distributorMoneyInvites: typeof shippedDistributorMoneyInvitesApi = import.meta.env.FEATURE_DISTRIBUTORS
  ? shippedDistributorMoneyInvitesApi
  : /* @__PURE__ */ unshipped<typeof shippedDistributorMoneyInvitesApi>('Distributors')

const groupMoneyInvites: typeof shippedGroupMoneyInvitesApi = import.meta.env.FEATURE_COLLABORATOR_GROUPS
  ? shippedGroupMoneyInvitesApi
  : /* @__PURE__ */ unshipped<typeof shippedGroupMoneyInvitesApi>('Collaborator groups')

export const moneyInvitesApi = {
  forProgram: (draft: MoneyInviteDraft) => api.post<MoneyInviteCount>('/programs/money-invites', draft),
  forDistributor: distributorMoneyInvites.forDistributor,
  forGroupMembers: groupMoneyInvites.forGroupMembers,
}
