import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useLinkClickHandler } from 'react-router-dom'
import { Alert, Button, Card, Checkbox, Flex, Input, Typography } from 'antd'
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons'
import { apiErrorMessage, apiFetch } from '../api/client'
import { useIsAdmin } from '../auth'
import ProductTable, { type TableQuery } from '../components/organisms/ProductTable'
import type { Category, Collection, Product } from '../types'

// archived: true = afficher aussi les produits archivés ; name, sku : recherches validées (texte contenu)
type Search = { name: string; sku: string }
type ProductFilters = TableQuery & Search & { archived: boolean }

function toParams({ archived, page, category, name, sku }: ProductFilters): URLSearchParams {
  const params = new URLSearchParams({ page: String(page) })
  if (!archived) params.set('archived', 'false')
  for (const id of category) params.append('category[]', String(id))
  if (name) params.set('name', name)
  if (sku) params.set('sku', sku)
  return params
}

const NO_FILTERS: ProductFilters = { archived: false, page: 1, category: [], name: '', sku: '' }

export default function ProductsPage() {
  const [filters, setFilters] = useState<ProductFilters>(NO_FILTERS)
  // texte en cours de saisie ; n'interroge l'API qu'à la validation (Entrée ou loupe)
  const [draft, setDraft] = useState<Search>({ name: '', sku: '' })
  const search = (field: keyof Search) => (text: string) => setFilters({ ...filters, [field]: text.trim(), page: 1 })
  const admin = useIsAdmin()
  const goNew = useLinkClickHandler<HTMLElement>('/products/new')

  const { data, isPending, isPlaceholderData, error } = useQuery({
    queryKey: ['products', filters],
    queryFn: () => apiFetch<Collection<Product>>(`/products?${toParams(filters)}`),
    placeholderData: keepPreviousData, // garde la page affichée pendant le chargement de la suivante
  })
  // shortcut: seules les 30 premières catégories sont chargées ; paginer au-delà.
  const categories = useQuery({ queryKey: ['categories'], queryFn: () => apiFetch<Collection<Category>>('/categories') })

  return (
    <Flex vertical gap="middle">
      <Flex justify="space-between" align="center">
        <Typography.Title level={1} className="page-title">Produits</Typography.Title>
        {admin && (
          <Button type="primary" icon={<PlusOutlined />} href="/products/new" onClick={goNew}>Nouveau produit</Button>
        )}
      </Flex>
      <Card size="small" title="Filtres">
        <Flex justify="space-between" align="center" wrap gap="small">
          <Input.Search
            aria-label="Rechercher par SKU"
            placeholder="SKU (ex. SKU-01)"
            allowClear
            className="search-input"
            value={draft.sku}
            onChange={(e) => setDraft({ ...draft, sku: e.target.value })}
            onSearch={search('sku')}
          />
          <Input.Search
            aria-label="Rechercher par nom"
            placeholder="Nom (ex. disque)"
            allowClear
            className="search-input"
            value={draft.name}
            onChange={(e) => setDraft({ ...draft, name: e.target.value })}
            onSearch={search('name')}
          />
          <Checkbox checked={filters.archived} onChange={(e) => setFilters({ ...filters, archived: e.target.checked, page: 1 })}>
            Afficher les archivés
          </Checkbox>
          {/* remet à zéro tous les filtres : nom, SKU, catégories, archivés et page */}
          <Button
            icon={<ReloadOutlined />}
            disabled={!filters.archived && !filters.name && !filters.sku && filters.category.length === 0 && !draft.name && !draft.sku}
            onClick={() => {
              setFilters(NO_FILTERS)
              setDraft({ name: '', sku: '' })
            }}
          >
            Réinitialiser les filtres
          </Button>
        </Flex>
      </Card>
      {error ? (
        <Alert type="error" showIcon title={apiErrorMessage(error)} />
      ) : (
        <ProductTable
          products={data?.member}
          loading={isPending || isPlaceholderData}
          total={data?.totalItems ?? 0}
          query={filters}
          categories={categories.data?.member ?? []}
          onChange={(query) => setFilters({ ...filters, ...query })}
        />
      )}
    </Flex>
  )
}
