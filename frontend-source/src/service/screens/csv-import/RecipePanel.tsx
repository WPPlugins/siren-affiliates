import { useState } from 'react'
import { ChevronDown, ChevronRight, Download } from 'lucide-react'
import type { RecipeData } from '@service/api/recipes'
import { Button, CodeBlock } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { downloadText, recipeFileName } from './results'

/**
 * The recipe the import sends, exactly as it goes to Siren, to copy or
 * download and use again, such as through MCP. Closed until the merchant
 * opens it.
 */
export function RecipePanel({ recipe, fileName }: { recipe: RecipeData; fileName: string }) {
  const { translate } = useTranslation()
  const [open, setOpen] = useState(false)
  const json = JSON.stringify(recipe, null, 2)

  return (
    <section className="mt-6 rounded-md border" aria-label={translate('Recipe')}>
      <button
        type="button"
        onClick={() => setOpen((current) => !current)}
        aria-expanded={open}
        className="flex w-full items-center gap-2 px-4 py-3 text-left text-sm font-medium hover:bg-muted/50"
      >
        {open ? <ChevronDown className="h-4 w-4" aria-hidden="true" /> : <ChevronRight className="h-4 w-4" aria-hidden="true" />}
        {translate('The recipe this import sends')}
      </button>
      {open && (
        <div className="space-y-3 border-t p-4">
          <p className="text-sm text-muted-foreground">
            {translate('Siren imports your file as this recipe. Copy or download it to run the same import again, or to send it through MCP.')}
          </p>
          <CodeBlock code={json} language="json" title={recipeFileName(fileName)} copyLabel={translate('Copy')} maxHeight="lg" testId="import-recipe-json" />
          <Button variant="outline" size="sm" onClick={() => downloadText(recipeFileName(fileName), `${json}\n`, 'application/json;charset=utf-8')}>
            <Download className="h-4 w-4" aria-hidden="true" />
            {translate('Download recipe')}
          </Button>
        </div>
      )}
    </section>
  )
}
