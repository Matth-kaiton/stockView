import { useRef } from 'react'
import { Button, Checkbox, Flex, Space, Table, Tag } from 'antd'
import type { TableColumnsType } from 'antd'
import { FilterFilled } from '@ant-design/icons'
import { Link } from 'react-router-dom'
import StockBadge from '../molecules/StockBadge'
import type { Category, Product } from '../../types'

export type TableQuery = { page: number; category: number[] }

type Props = {
  products: Product[] | undefined
  loading: boolean
  total: number
  query: TableQuery
  categories: Category[]
  onChange: (query: TableQuery) => void
}

// Déclencheur de filtre atteignable au Tab et nommé : celui d'antd est un span tabIndex=-1 libellé « filter ».
// Entrée/Espace sur le bouton produit un clic, qui ouvre le menu du filtre.
const filterIcon = (label: string) => (filtered: boolean) => (
  <Button type={filtered ? 'link' : 'text'} size="small" aria-label={label} icon={<FilterFilled />} />
)

// Pagination et filtres côté serveur (20 par page, tri par SKU imposé par l'API) : la page charge, le tableau affiche.
export default function ProductTable({ products, loading, total, query, categories, onChange }: Props) {
  // Menu de filtre sans boutons OK/Réinitialiser (la réinitialisation est dans la carte Filtres de la page) :
  // le filtre s'applique à la fermeture du menu.
  const applyCategory = useRef<() => void>(undefined)
  const columns: TableColumnsType<Product> = [
    { title: 'SKU', dataIndex: 'sku' },
    {
      title: 'Nom',
      key: 'name',
      render: (_, p) => (
        <Space>
          <Link to={`/products/${p.id}`}>{p.name}</Link>
          {p.archived && <Tag>archivé</Tag>}
        </Space>
      ),
    },
    {
      title: 'Catégorie',
      key: 'category',
      filterIcon: filterIcon('Filtrer par catégorie'),
      filteredValue: query.category.length ? query.category.map(String) : null,
      filterDropdownProps: { onOpenChange: (open) => !open && applyCategory.current?.() },
      filterDropdown: ({ selectedKeys, setSelectedKeys, confirm }) => {
        applyCategory.current = () => confirm({ closeDropdown: false })
        return (
          <Checkbox.Group className="filter-dropdown" value={selectedKeys as string[]} onChange={(keys) => setSelectedKeys(keys)}>
            <Flex vertical gap="small">
              {categories.map((c) => <Checkbox key={c.id} value={String(c.id)}>{c.name}</Checkbox>)}
            </Flex>
          </Checkbox.Group>
        )
      },
      render: (_, p) => p.category.name,
    },
    { title: 'Quantité', key: 'quantity', render: (_, p) => <StockBadge product={p} /> },
  ]

  return (
    <Table<Product>
      rowKey="id"
      columns={columns}
      dataSource={products}
      loading={loading}
      pagination={{ current: query.page, pageSize: 20, total, showSizeChanger: false }}
      // un filtre qui change ramène à la page 1
      onChange={(pagination, filters, _sorter, { action }) =>
        onChange({
          page: action === 'paginate' ? (pagination.current ?? 1) : 1,
          category: (filters.category ?? []).map(Number),
        })
      }
    />
  )
}
