import { useNavigate } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { Button } from '@service/components/ui'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { CollaboratorImport } from './CollaboratorImport'

/**
 * The Collaborators page's CSV import, at /collaborators/import. Siren Cloud
 * and WordPress share it. Email options show only where the platform hands
 * over its invitation editor.
 */
export function CollaboratorImportScreen() {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  return (
    <div className="max-w-4xl">
      <div className="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/collaborators')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <h1 className="text-2xl font-semibold">{translate('Import collaborators')}</h1>
      </div>
      <CollaboratorImport />
    </div>
  )
}
