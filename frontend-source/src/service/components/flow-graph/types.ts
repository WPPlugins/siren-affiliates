/**
 * The graph a flow chart draws. It knows nothing about what the records are,
 * so a record chain and a program map can both hand it their nodes.
 *
 * A node sits in one phase and in one or more lanes. A node in several lanes is
 * a record several paths share, and it is drawn once across them.
 */

/** A lane is one way through the graph. */
export interface FlowLane {
  id: string
  /** Folds with the branches that didn't count, even when it counted itself. */
  foldable?: boolean
}

export interface FlowNode<TData> {
  id: string
  /** The column, or the row on a phone. */
  phase: number
  lanes: string[]
  /** Whether a path that stops at this node counted. */
  countsWhenLast: boolean
  /** Draws a dashed card, for a stop. */
  dashed?: boolean
  /** Draws its content as a label on a line, with no card round it. */
  plain?: boolean
  /** Where the node sits in a chart drawn by {@link BlockFlowGraph}. */
  block?: FlowNodeBlock
  data: TData
}

/** A card's place in a chart of stacked blocks, where a block is one card or one box of cards. */
export interface FlowNodeBlock {
  /** The box the card sits in. Its cards stay together in the box's column. */
  box?: string
  /** Where the card sits in its column. Lower comes first. */
  order: number
  /** The cards this one lines up with, in place of the cards joined to it. */
  anchors?: string[]
  /** Takes the lines of a box as one line, so a box sends one line however many cards it holds. */
  collects?: boolean
  /** Goes first in its column, whatever its lines want. */
  lead?: boolean
  /** How much further left than usual its collecting rail runs, so two rails in one gap never overlap. */
  railOffset?: number
}

/**
 * `renew` and `refund` are a later sale or refund, which may move a path to
 * another lane. `end` is a branch that stops. `points` adds points to a pool, and
 * draws dashed. A `ref` edge is drawn but is no step of any path.
 */
export type FlowEdgeKind = '' | 'end' | 'renew' | 'refund' | 'points'

export interface FlowEdge {
  from: string
  to: string
  kind: FlowEdgeKind
  ref?: boolean
  /** A step drawn as a short line from the foot of one card to the head of the card under it, in the same column. */
  stub?: boolean
  /**
   * Which lanes a `renew` edge joins, as pairs of the lane it leaves and the lane
   * it enters. A path takes the edge only from the lane that leads to it, so one
   * engagement's renewal never reads as another's route through a sale they share.
   */
  carries?: Array<[string, string]>
}

export interface FlowGraphModel<TData> {
  lanes: FlowLane[]
  nodes: Array<FlowNode<TData>>
  edges: FlowEdge[]
}

/** A node as a card draws it. */
export interface FlowViewNode<TData> extends FlowNode<TData> {
  fold: false
  counted: boolean
  current: boolean
}

/** One card for the folded lanes of a phase. */
export interface FlowFoldNode<TData> {
  id: string
  phase: number
  lanes: string[]
  fold: true
  dashed: true
  counted: false
  current: false
  countsWhenLast: false
  members: Array<FlowNode<TData>>
}

export type FlowViewEntry<TData> = FlowViewNode<TData> | FlowFoldNode<TData>

export interface FlowViewEdge extends FlowEdge {
  counted: boolean
}

export interface FlowPath {
  ids: string[]
  counted: boolean
  /** Where the path leaves through a renewal or refund, as an index into `ids`. */
  detourAt?: number
}

export interface FlowGraphView<TData> {
  nodes: Array<FlowViewEntry<TData>>
  edges: FlowViewEdge[]
  byId: Map<string, FlowViewEntry<TData>>
  paths: FlowPath[]
  /** How many lanes are folded away. */
  folded: number
}

/** What placing a graph needs from its nodes: where each sits, and whether it counted. */
export interface FlowPlacedNode {
  id: string
  phase: number
  counted: boolean
}

/**
 * Cards drawn one above the other as a single step of the graph. Lines reach them
 * along a rail down each side, so a split can name more cards than fit across.
 */
export interface FlowStack {
  id: string
  members: string[]
}

export interface FlowPlacement {
  nodes: FlowPlacedNode[]
  edges: FlowViewEdge[]
  stacks?: FlowStack[]
  /** Keeps the order the nodes came in, rather than moving those that didn't count outside. */
  keepOrder?: boolean
  /** Centres each row across the chart, so a card that a line leaves to one side never pushes the rows under it off the chart. */
  centerRows?: boolean
}

export interface FlowRect {
  left: number
  top: number
  width: number
  height: number
}

export interface FlowRoute {
  key: string
  edge: FlowViewEdge
  d: string
  /** A short line between two records in one phase. */
  side: boolean
  /** Ends on another line, so it has no arrowhead. */
  joins?: boolean
  /** The route as straight runs and turns, so a stretch several routes share can be drawn once. */
  parts?: FlowRoutePart[]
}

/** One stretch of a route: a level or upright run, or a turn drawn as it is. */
export type FlowRoutePart =
  | { kind: 'h' | 'v'; at: number; from: number; to: number }
  | { kind: 'raw'; start: [number, number]; command: string; end?: boolean }

/** A stretch of line at rest, drawn once whichever routes share it. */
export interface FlowRestPiece {
  d: string
  /** The routes that run along it. */
  keys: string[]
  /** Whether a route ends here, so it wears the arrowhead. */
  end: boolean
  /** Whether a route that counted runs along it. */
  counted: boolean
  /** Dashed, when every route along it adds points. */
  points: boolean
  /** Dotted, for a short line between two records. */
  side: boolean
}

export interface FlowLayout {
  rects: Map<string, FlowRect>
  routes: FlowRoute[]
  width: number
  height: number
  /** The routes split into stretches. When present, these draw in place of `routes` at rest. */
  pieces?: FlowRestPiece[]
  /** The boxes cards sit in, by id. */
  boxes?: Map<string, FlowRect>
  /** Cards a phone stacks, whose lines run along the side rather than through the head and foot. */
  stacked?: Set<string>
}
