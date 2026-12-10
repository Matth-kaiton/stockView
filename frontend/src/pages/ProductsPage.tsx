import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { apiErrorMessage, apiFetch } from '../api/client'
import { useIsAdmin } from '../auth'
import { stockLevel } from '../stock'
import type { Collection, Product } from '../types'

// archived: true = afficher aussi les produits archivés
type ProductFilters = { archived: boolean }

function toParams(filters: ProductFilters): Record<string, string> {
  return filters.archived ? {} : { archived: 'false' }
}

export default function ProductsPage() {
  const [filters, setFilters] = useState<ProductFilters>({ archived: false })
  const admin = useIsAdmin()
  // shortcut: seule la 1re page (30 éléments par défaut) est chargée ; ajouter la pagination au-delà de 30 produits.
  const { data, isPending, error } = useQuery({
    queryKey: ['products', filters],
    queryFn: () => apiFetch<Collection<Product>>(`/products?${new URLSearchParams(toParams(filters))}`),
  })

  return (
    <main>
      <h1>Produits</h1>
      {admin && (
        <p>
          <Link to="/products/new">Nouveau produit</Link> · <Link to="/categories">Catégories</Link>
        </p>
      )}
      <fieldset>
        <legend>Filtres</legend>
        <label>
          <input type="checkbox" checked={filters.archived} onChange={(e) => setFilters({ ...filters, archived: e.target.checked })} />{' '}
          Afficher les archivés
        </label>
      </fieldset>
      {isPending ? (
        <p>Chargement…</p>
      ) : error ? (
        <p role="alert">{apiErrorMessage(error)}</p>
      ) : (
        <table>
          <thead>
            <tr><th>SKU</th><th>Nom</th><th>Catégorie</th><th>Quantité</th></tr>
          </thead>
          <tbody>
            {data.member.map((p) => (
              <tr key={p.id} className={`stock-${stockLevel(p)}`}>
                <td>{p.sku}</td>
                <td>
                  <Link to={`/products/${p.id}`}>{p.name}</Link>
                  {p.archived && ' (archivé)'}
                </td>
                <td>{p.category.name}</td>
                <td>{p.quantity}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </main>
  )
}
