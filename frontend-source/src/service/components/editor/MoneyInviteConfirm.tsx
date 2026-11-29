/* eslint-disable react-refresh/only-export-components -- the hook and its tested copy helpers are one contract */
import { useCallback, useRef, useState, type ReactNode } from 'react'
import type { MoneyInviteCount } from '@service/api/moneyInvites'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@service/components/ui'
import { fill, useTranslation, type TranslationFunctions } from '@service/i18n'

/**
 * The confirmation an editor opens before a save that would start paying
 * people money, since each of them who has no Siren account yet is then
 * emailed an invite to create one (Alex, 2026-11-14 19:52).
 *
 * `request()` replaces the editor's own save call:
 *
 * 1. It asks `preview()` how many people the save would email an invite:
 *    those it would start paying money who have no Siren account yet.
 * 2. With 0 it saves at once and opens nothing.
 * 3. Otherwise it opens the dialog, titled "Send account invites?",
 *    which reads {@link moneyInviteSentence}. "Save and send invites"
 *    saves, and shows "Saving..." while it does, as the editors' own save
 *    buttons do. "Go back" closes it and saves nothing.
 * 4. When the preview fails it saves nothing and shows
 *    {@link MONEY_INVITE_COPY.previewFailed} in the dialog's place, so a
 *    save never sends invites nobody was warned about.
 *
 * Siren Cloud only: an editor on WordPress passes `enabled: false`, and
 * `request()` saves at once without asking.
 *
 * The dialog is the shared ConfirmDialog (`@service/components/confirm-dialog`),
 * as TaxesConfirmDialog uses it, and every string goes through
 * `useTranslation().translate`. {@link MONEY_INVITE_COPY} and the sentence
 * {@link moneyInviteSentence} builds are the English source strings.
 *
 * Packet pkt/money-confirm.
 */
export const MONEY_INVITE_COPY = {
  title: 'Send account invites?',
  confirm: 'Save and send invites',
  cancel: 'Go back',
  busy: 'Saving...',
  previewFailed: "Siren couldn't check who this would invite, so nothing was saved. Try again.",
  previewFailedTitle: 'Nothing was saved',
  close: 'Close',
} as const

/**
 * The dialog's sentence: "Saving this will email 3 people who don't have a
 * Siren account yet an invite to create one, because it starts paying them
 * money. Is that what you meant?", with "1 person who doesn't have a Siren
 * account yet" for one and "more than 1,000 people who don't have a Siren
 * account yet" when the count stopped at its limit.
 */
export function moneyInviteSentence(answer: MoneyInviteCount): string {
  return buildSentence(answer, {
    translate: (text) => text,
    translatePlural: (singular, plural, count) => (count === 1 ? singular : plural),
  })
}

/** Builds the sentence from whole translated templates, then fills the count in. */
function buildSentence(answer: MoneyInviteCount, { translate, translatePlural }: TranslationFunctions): string {
  const count = answer.count.toLocaleString('en-US')
  const who = answer.more
    ? fill(translate("more than {count} people who don't have a Siren account yet"), { count })
    : fill(
        translatePlural(
          '{count} person who doesn\'t have a Siren account yet',
          "{count} people who don't have a Siren account yet",
          answer.count,
        ),
        { count },
      )
  return fill(
    translate('Saving this will email {who} an invite to create one, because it starts paying them money. Is that what you meant?'),
    { who },
  )
}

export interface MoneyInviteConfirmOptions {
  preview: () => Promise<MoneyInviteCount>
  save: () => Promise<void>
  enabled?: boolean
  /** Called when the person chooses Go back. */
  onCancel?: () => void
}

export interface MoneyInviteConfirm {
  request: () => Promise<void>
  dialog: ReactNode
}

export function useMoneyInviteConfirm({ preview, save, enabled = true, onCancel }: MoneyInviteConfirmOptions): MoneyInviteConfirm {
  const translation = useTranslation()
  const { translate } = translation
  const [answer, setAnswer] = useState<MoneyInviteCount | null>(null)
  const [failed, setFailed] = useState(false)
  const confirming = useRef(false)

  const request = useCallback(async () => {
    if (!enabled) {
      await save()
      return
    }
    let counted: MoneyInviteCount
    try {
      counted = await preview()
    } catch (error) {
      console.error('Counting the invites a save would send failed', error)
      setFailed(true)
      return
    }
    if (counted.count === 0) {
      await save()
      return
    }
    setAnswer(counted)
  }, [enabled, preview, save])

  const dialog = (
    <>
      <ConfirmDialog
        open={answer !== null}
        onOpenChange={(open) => {
          if (!open) {
            if (!confirming.current) onCancel?.()
            confirming.current = false
            setAnswer(null)
          }
        }}
        title={translate(MONEY_INVITE_COPY.title)}
        description={answer ? buildSentence(answer, translation) : ''}
        confirmLabel={translate(MONEY_INVITE_COPY.confirm)}
        cancelLabel={translate(MONEY_INVITE_COPY.cancel)}
        busyLabel={translate(MONEY_INVITE_COPY.busy)}
        destructive={false}
        onConfirm={async () => {
          confirming.current = true
          try {
            await save()
          } catch (error) {
            confirming.current = false
            throw error
          }
        }}
      />
      <Dialog open={failed} onOpenChange={setFailed}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate(MONEY_INVITE_COPY.previewFailedTitle)}</DialogTitle>
            <DialogDescription>{translate(MONEY_INVITE_COPY.previewFailed)}</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setFailed(false)}>
              {translate(MONEY_INVITE_COPY.close)}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )

  return { request, dialog }
}
