import { useNavigate } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { Button } from '@service/components/ui'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { CsvImport } from '../../csv-import'

/**
 * The Products page's CSV import, at /products/import. It runs the shared CSV
 * import with the type set to products, so it skips the question of what the
 * file holds.
 */
export function ProductImportScreen() {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  return (
    <div className="max-w-4xl">
      <div className="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/products')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <h1 className="text-2xl font-semibold">{translate('Import products')}</h1>
      </div>
      <CsvImport type="products" />
    </div>
  )
}
