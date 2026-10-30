import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { CustomCurrenciesManager } from './CustomCurrenciesManager'

/**
 * Siren Cloud's Currencies screen: the org's custom currencies, with adding,
 * editing and deleting, on a page of their own.
 *
 * It shows the same manager as the Manage Currencies dialog WordPress keeps,
 * so the two can't drift apart.
 */
export function CurrenciesScreen() {
  const { translate } = useTranslation()

  return (
    <CustomCurrenciesManager
      active
      header={(addButton) => (
        <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
          <h1 className="text-2xl font-semibold flex items-center">
            {translate('Currencies')}
            <HelpTooltip topic="custom-currencies" side="right" />
          </h1>
          {addButton}
        </div>
      )}
    />
  )
}
