import { Sparkles } from 'lucide-react'
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { CreateProgramChooser } from './CreateProgramChooser'

/**
 * The "Add a program / distributor" splash: a calm landing that lets the
 * merchant choose how to create — from scratch or from a recipe — instead of
 * dropping them straight onto a blank form.
 */
export function CreateProgramSplash({
  open,
  onOpenChange,
  kind,
  onBlank,
  onBrowse,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  kind: 'programs' | 'distributors'
  onBlank: () => void
  onBrowse: () => void
}) {
  const { translate } = useTranslation()
  const isDistributors = kind === 'distributors'

  const close = () => onOpenChange(false)

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-4xl">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2 text-lg">
            <Sparkles className="h-5 w-5 text-primary" aria-hidden="true" />
            {isDistributors ? translate('Add a distributor') : translate('Add an incentive program')}
          </DialogTitle>
          <DialogDescription>
            {translate('Two ways to a working setup in minutes. Build your own, or start from a proven recipe.')}
          </DialogDescription>
        </DialogHeader>
        <div className="pt-2">
          <CreateProgramChooser
            kind={kind}
            onBlank={() => {
              close()
              onBlank()
            }}
            onBrowse={() => {
              close()
              onBrowse()
            }}
          />
        </div>
      </DialogContent>
    </Dialog>
  )
}
