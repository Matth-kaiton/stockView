import { useState } from 'react'
import { Alert, Button, Form, Input, Space, Table } from 'antd'
import type { TableColumnsType } from 'antd'
import { useApiFormErrors } from '../../formErrors'
import type { Category } from '../../types'

type Renamed = { id: number; name: string }

type Props = {
  categories: Category[] | undefined
  loading: boolean
  onRename: (c: Renamed) => Promise<unknown>
  // appelé à l'ouverture d'un renommage : efface l'erreur du précédent
  onEditStart: () => void
  pending: boolean
  error: unknown
}

// Noms affichés tels que renvoyés par l'API (déjà en minuscules). Pas de suppression.
export default function CategoryList({ categories, loading, onRename, onEditStart, pending, error }: Props) {
  const [editing, setEditing] = useState<number | null>(null)

  const columns: TableColumnsType<Category> = [
    {
      title: 'Nom',
      key: 'name',
      render: (_, c) =>
        editing === c.id ? (
          <RenameForm
            category={c}
            onSubmit={(name) => onRename({ id: c.id, name }).then(() => setEditing(null), () => {})}
            onCancel={() => setEditing(null)}
            pending={pending}
            error={error}
          />
        ) : (
          c.name
        ),
    },
    {
      title: 'Actions',
      key: 'actions',
      align: 'right',
      render: (_, c) =>
        editing !== c.id && (
          <Button onClick={() => { onEditStart(); setEditing(c.id) }}>Renommer</Button>
        ),
    },
  ]

  return <Table<Category> rowKey="id" columns={columns} dataSource={categories} loading={loading} pagination={false} />
}

const FIELDS = ['name'] as const

type RenameProps = { category: Category; onSubmit: (name: string) => void; onCancel: () => void; pending: boolean; error: unknown }

// un formulaire (et une instance useForm) par ouverture : repart toujours du nom actuel
function RenameForm({ category, onSubmit, onCancel, pending, error }: RenameProps) {
  const [form] = Form.useForm<{ name: string }>()
  const alert = useApiFormErrors(form, error, FIELDS)

  return (
    <Form form={form} layout="inline" initialValues={{ name: category.name }} onFinish={(v) => onSubmit(v.name)}>
      <Form.Item label="Nouveau nom" name="name" rules={[{ required: true }]}>
        <Input autoFocus />
      </Form.Item>
      <Space>
        <Button type="primary" htmlType="submit" loading={pending}>Enregistrer</Button>
        <Button onClick={onCancel}>Annuler</Button>
      </Space>
      {alert && <Alert type="error" showIcon title={alert} className="error" />}
    </Form>
  )
}
