import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Alert, Card, Flex, Typography } from 'antd'
import { apiErrorMessage, apiFetch } from '../api/client'
import CategoryCreateForm from '../components/organisms/CategoryCreateForm'
import CategoryList from '../components/organisms/CategoryList'
import type { Category, Collection } from '../types'

export default function CategoriesPage() {
  const queryClient = useQueryClient()

  // shortcut: seules les 30 premières catégories sont chargées ; paginer au-delà.
  const categories = useQuery({ queryKey: ['categories'], queryFn: () => apiFetch<Collection<Category>>('/categories') })

  const create = useMutation({
    mutationFn: (name: string) => apiFetch('/categories', { method: 'POST', body: JSON.stringify({ name }) }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['categories'] }),
  })

  const rename = useMutation({
    mutationFn: (c: { id: number; name: string }) =>
      apiFetch(`/categories/${c.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ name: c.name }),
        headers: { 'Content-Type': 'application/merge-patch+json' },
      }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['categories'] }),
  })

  return (
    <Flex vertical gap="middle">
      <Typography.Title level={1} className="page-title">Catégories</Typography.Title>
      <Card>
        <CategoryCreateForm onSubmit={create.mutateAsync} pending={create.isPending} error={create.error} />
      </Card>
      {categories.error ? (
        <Alert type="error" showIcon title={apiErrorMessage(categories.error)} />
      ) : (
        <CategoryList
          categories={categories.data?.member}
          loading={categories.isPending}
          onRename={rename.mutateAsync}
          onEditStart={rename.reset}
          pending={rename.isPending}
          error={rename.error}
        />
      )}
    </Flex>
  )
}
