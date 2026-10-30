import { useEffect, useState } from 'react'
import { Package } from 'lucide-react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { api } from '@service/api/client'

/**
 * The portal's "Your products": the products a collaborator earns from, by
 * name only. It stays hidden while they own none.
 */
export function YourProductsCard({ collaboratorId }: { collaboratorId: number }) {
  const { translate } = useTranslation()
  const [products, setProducts] = useState<{ id: number; name: string }[]>([])

  useEffect(() => {
    let cancelled = false

    api
      .get<{ products?: { id: number; name: string }[] }>(`/collaborators/${collaboratorId}`, { fields: 'products' })
      .then((profile) => {
        if (!cancelled) setProducts(profile.products ?? [])
      })
      .catch(() => {
        if (!cancelled) setProducts([])
      })

    return () => {
      cancelled = true
    }
  }, [collaboratorId])

  if (products.length === 0) {
    return null
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Package className="h-4 w-4" aria-hidden="true" />
          {translate('Your products')}
        </CardTitle>
        <CardDescription>{translate('You earn when these sell, through programs that reward product sales.')}</CardDescription>
      </CardHeader>
      <CardContent>
        <ul className="list-disc space-y-1 pl-5 text-sm">
          {products.map((product) => (
            <li key={product.id}>{product.name}</li>
          ))}
        </ul>
      </CardContent>
    </Card>
  )
}
