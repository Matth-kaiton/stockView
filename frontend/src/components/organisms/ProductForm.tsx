import { Alert, Button, Checkbox, Form, Input, InputNumber, Select } from 'antd'
import { useApiFormErrors } from '../../formErrors'
import type { Category, Product } from '../../types'

// Valeurs telles que saisies ; la page les convertit pour l'API (prix avec virgule, description vide…).
export type ProductValues = {
  sku: string
  name: string
  description?: string
  price: string
  category: string // IRI de la catégorie
  alertThreshold: number
  archived: boolean
}

type Props = {
  product?: Product // absent en création ; lu au montage seulement (initialValues)
  categories: Category[]
  onSubmit: (values: ProductValues) => void
  pending: boolean
  error: unknown
}

// mêmes noms que les champs de l'API : les violations 422 retombent sous le bon champ
const FIELDS = ['sku', 'name', 'description', 'price', 'category', 'alertThreshold', 'archived'] as const

export default function ProductForm({ product, categories, onSubmit, pending, error }: Props) {
  const [form] = Form.useForm<ProductValues>()
  const alert = useApiFormErrors(form, error, FIELDS)

  return (
    <Form<ProductValues>
      form={form}
      layout="vertical"
      onFinish={onSubmit}
      initialValues={{
        sku: product?.sku,
        name: product?.name,
        description: product?.description ?? '',
        price: product?.price,
        category: product?.category['@id'],
        alertThreshold: product?.alertThreshold ?? 0,
        archived: product?.archived ?? false,
      }}
    >
      <Form.Item label="SKU" name="sku" rules={[{ required: true }]}>
        <Input />
      </Form.Item>
      <Form.Item label="Nom" name="name" rules={[{ required: true }]}>
        <Input />
      </Form.Item>
      <Form.Item label="Description" name="description">
        <Input.TextArea autoSize={{ minRows: 3 }} />
      </Form.Item>
      <Form.Item label="Prix (€)" name="price" rules={[{ required: true }]}>
        <Input inputMode="decimal" />
      </Form.Item>
      <Form.Item label="Catégorie" name="category" rules={[{ required: true }]}>
        <Select placeholder="Choisir…" options={categories.map((c) => ({ value: c['@id'], label: c.name }))} />
      </Form.Item>
      <Form.Item label="Seuil d'alerte" name="alertThreshold" rules={[{ required: true }]}>
        <InputNumber min={0} precision={0} />
      </Form.Item>
      {/* décochée → archived: false : sert aussi à désarchiver */}
      <Form.Item name="archived" valuePropName="checked">
        <Checkbox>Archivé</Checkbox>
      </Form.Item>
      {alert && <Form.Item><Alert type="error" showIcon title={alert} className="error" /></Form.Item>}
      <Button type="primary" htmlType="submit" loading={pending}>Enregistrer</Button>
    </Form>
  )
}
