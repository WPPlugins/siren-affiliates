import type { EditorTranslation } from '@service/components/editor/types'
import type { HelpTopic } from './help-content'

/**
 * What one create wizard step does, as short documentation: a heading, two
 * or three plain sentences on what Siren does as a result of the step (and
 * what it doesn't do, where people would assume it does), and the help
 * article that covers the topic, when the app already links one.
 */
export interface WizardStepDoc {
  heading: string
  sentences: string[]
  /** Opens in the help drawer as "Learn more". Left out where no article covers the step. */
  learnMore?: HelpTopic
}

export type ProgramStepDocKey = 'basics' | 'who' | 'links' | 'rules' | 'after' | 'credit' | 'sale' | 'earn' | 'review'
export type NotificationStepDocKey = 'trigger' | 'recipients' | 'timing' | 'conditions' | 'content' | 'review'
export type DistributorStepDocKey = 'basics' | 'who' | 'points' | 'rules' | 'schedule' | 'pool' | 'split' | 'conditions' | 'review'

/**
 * Every program create step's explanation, keyed by step, in one place so the
 * help docs can reuse the same words. The wizard shows it in the card above
 * the flowchart. Every sentence goes through `translate` whole.
 */
export function programStepDocs({ translate }: EditorTranslation): Record<ProgramStepDocKey, WizardStepDoc> {
  return {
    basics: {
      heading: translate('What the basics set'),
      sentences: [
        translate('Name the program and pick the currency its rewards are counted in.'),
        translate('A program you leave inactive earns no one a reward until you turn it on.'),
        translate('In a program group, only one program in the group rewards each sale.'),
      ],
      learnMore: 'what-is-program',
    },
    who: {
      heading: translate('Who can earn'),
      sentences: [
        translate('Pick the collaborators who can earn from this program, or tie it to a collaborator group so everyone in the group can.'),
        translate('Siren credits a sale only to someone on this list.'),
      ],
      learnMore: 'what-is-collaborator',
    },
    links: {
      heading: translate('How a customer gets linked'),
      sentences: [
        translate('Engagement types are the actions that link a customer to a collaborator, such as a visit through a referral link or a coupon code.'),
        translate('Siren records each one as an engagement, and a later sale from that customer can earn the collaborator a reward.'),
        translate('The link lasts for the days you set, or with no time limit when you leave it blank.'),
      ],
      learnMore: 'what-is-engagement',
    },
    rules: {
      heading: translate('What happens before a sale'),
      sentences: [
        translate('Customer filters decide which customers this program can link to a collaborator.'),
        translate('Siren checks them before it records an engagement, so a customer a filter turns away never counts toward this program.'),
      ],
    },
    after: {
      heading: translate('What happens after a sale'),
      sentences: [
        translate('Auto-approve approves a conversion as soon as its sale completes, so you skip reviewing it by hand.'),
        translate('Approving marks the reward as owed, and post-conversion actions, such as lifetime customer links, run then.'),
        translate("Neither one sends money."),
      ],
      learnMore: 'what-is-conversion',
    },
    credit: {
      heading: translate('How credit is decided'),
      sentences: [
        translate('When several collaborators have engagements with the same customer, this decides who gets the credit for the sale.'),
        translate('Some choices give one collaborator the whole reward, and others share it.'),
      ],
      learnMore: 'attribution-model',
    },
    sale: {
      heading: translate('What the reward is worked out from'),
      sentences: [
        translate('Choose which parts of a sale count, such as products, shipping or taxes.'),
        translate('Siren adds up only the parts you include, then works out the reward from that total.'),
      ],
      learnMore: 'commission-calculation',
    },
    earn: {
      heading: translate('What Siren records'),
      sentences: [
        translate('Set what a collaborator earns for each sale or lead.'),
        translate('When Siren credits a conversion, it records the reward as an obligation, which is what you owe the collaborator.'),
        translate("It doesn't send money. You pay obligations later, through payouts."),
      ],
      learnMore: 'what-is-obligation',
    },
    review: {
      heading: translate('What creating the program does'),
      sentences: [
        translate('Check each step, then create the program with the status you chose in the first step.'),
        translate('Once it is active, Siren records engagements, conversions and obligations for it.'),
        translate('Money moves only when you run a payout.'),
      ],
    },
  }
}

/**
 * Every distributor create step's explanation, keyed by step, as
 * `programStepDocs` holds the program's.
 */
export function distributorStepDocs({ translate }: EditorTranslation): Record<DistributorStepDocKey, WizardStepDoc> {
  return {
    basics: {
      heading: translate('What a distributor does'),
      sentences: [
        translate('A distributor pays collaborators on a schedule. It can pay each person a bonus on their own results, or split a share of revenue among a team by how they perform.'),
        translate('Name it and pick the currency it pays in.'),
      ],
      learnMore: 'what-is-distributor',
    },
    who: {
      heading: translate('Who can earn'),
      sentences: [
        translate('Pick the collaborators who can earn a share, or tie the distributor to a collaborator group.'),
        translate('Only people on this list collect points or get a share of the pool.'),
      ],
      learnMore: 'what-is-collaborator',
    },
    points: {
      heading: translate('How points add up'),
      sentences: [
        translate('Choose which actions earn a collaborator points, such as a visit through their referral link.'),
        translate("Siren adds up each collaborator's points over the period, and the split reads them."),
      ],
      learnMore: 'distributor-metrics',
    },
    rules: {
      heading: translate('What happens before and after'),
      sentences: [
        translate('Customer filters decide which customers can earn a collaborator points.'),
        translate('Post-allocation actions run after each distribution records its obligations.'),
      ],
    },
    schedule: {
      heading: translate('What happens on the schedule'),
      sentences: [
        translate('On the day you choose, Siren records what it owes each collaborator as an obligation.'),
        translate("It doesn't send money. You pay obligations through payouts."),
        translate('Points then start again from zero.'),
      ],
      learnMore: 'distributor-schedule',
    },
    pool: {
      heading: translate('How much it pays'),
      sentences: [
        translate("For a bonus, each person is paid what they earn, and points count as money. For a shared pool, Siren sets aside a share of the period's revenue."),
        translate('Choose this first, so the amounts you enter next are in the right unit.'),
      ],
      learnMore: 'distributor-amount',
    },
    split: {
      heading: translate('How the pool is divided'),
      sentences: [
        translate('Choose how the pool is divided among collaborators with points: equally, by points, or all to the top scorer.'),
        translate('A collaborator with no points in the period gets no share.'),
      ],
      learnMore: 'distributor-pool',
    },
    conditions: {
      heading: translate('Who qualifies to be paid'),
      sentences: [
        translate('Add what a person must do in the period to be paid, such as a number of sales.'),
        translate('A person who misses one gets nothing for that period.'),
        translate('With no conditions, everyone who earns points is paid.'),
      ],
    },
    review: {
      heading: translate('What creating the distributor does'),
      sentences: [
        translate('Check each step, then create the distributor.'),
        translate('While it is active, Siren counts points and records obligations on each scheduled day.'),
        translate('Money moves only when you run a payout.'),
      ],
    },
  }
}

/**
 * Every notification create step's explanation, keyed by step, as
 * `programStepDocs` holds the program's.
 */
export function notificationStepDocs({ translate }: EditorTranslation): Record<NotificationStepDocKey, WizardStepDoc> {
  return {
    trigger: {
      heading: translate('What the trigger does'),
      sentences: [
        translate('Pick the event that sends this notification, such as a reward being earned.'),
        translate('Settings narrow it to the events you care about. With none set, every event counts.'),
      ],
    },
    recipients: {
      heading: translate('Who gets it'),
      sentences: [
        translate('Pick a collaborator, a person on your team, or an address you type.'),
        translate('You can limit collaborators to those tied to the programs or groups you pick.'),
      ],
    },
    timing: {
      heading: translate('When it sends'),
      sentences: [
        translate('Send as soon as the event happens, or wait a set time first.'),
        translate('The wait counts from the event.'),
      ],
    },
    conditions: {
      heading: translate('Who it is for'),
      sentences: [
        translate('Conditions are tests about the person who would get the notification.'),
        translate('They get it only when every condition is true. With none, everyone you picked gets it.'),
      ],
    },
    content: {
      heading: translate('What it says'),
      sentences: [
        translate('Siren starts you with its own wording for this trigger and recipient. Change any of it.'),
        translate('Merge tags fill in values, such as the collaborator\'s name or the reward.'),
        translate('Creating the notification saves it. It sends only while it is on.'),
      ],
    },
    review: {
      heading: translate('What creating the notification does'),
      sentences: [
        translate('Check each step, then create the notification.'),
        translate('Once it is on, Siren sends it each time the event happens, as you set it.'),
      ],
    },
  }
}

export type ImportStepDocKey = 'customize' | 'addons' | 'records' | 'review'

/**
 * The recipe import wizard's step explanations, as `programStepDocs` holds
 * the program's. The wizard shows each in the StepExplainerCard right under
 * the step heading. None repeats the heading.
 *
 * - customize: heading "What these values do", sentences "These are the
 *   numbers the recipe starts with.", "You can change each one later on the
 *   record it sets."
 * - addons: heading "What add-ons do", sentences "Each add-on turns on one
 *   more thing with this recipe.", "Leave them off to import the recipe as it
 *   is."
 * - records: heading "What your choice does", sentences "This recipe works
 *   with records you already have.", "Choose one on each card below.",
 *   "Siren links the recipe to your choice and changes nothing else about
 *   it."
 * - review: heading "What importing does", sentences "Siren adds what's
 *   listed below and links it to the records you chose.", "You can follow
 *   the import on the next screen."
 */
export function importStepDocs({ translate }: EditorTranslation): Record<ImportStepDocKey, WizardStepDoc> {
  return {
    customize: {
      heading: translate('What these values do'),
      sentences: [translate('These are the numbers the recipe starts with.'), translate('You can change each one later on the record it sets.')],
    },
    addons: {
      heading: translate('What add-ons do'),
      sentences: [translate('Each add-on turns on one more thing with this recipe.'), translate('Leave them off to import the recipe as it is.')],
    },
    records: {
      heading: translate('What your choice does'),
      sentences: [
        translate('This recipe works with records you already have.'),
        translate('Choose one on each card below.'),
        translate('Siren links the recipe to your choice and changes nothing else about it.'),
      ],
    },
    review: {
      heading: translate('What importing does'),
      sentences: [
        translate("Siren adds what's listed below and links it to the records you chose."),
        translate('You can follow the import on the next screen.'),
      ],
    },
  }
}
