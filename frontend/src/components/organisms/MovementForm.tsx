import { Alert, Button, Form, Input, InputNumber, Select } from 'antd'
import { useApiFormErrors } from '../../formErrors'
import type { MovementType } from '../../types'

export type MovementValues = { type: MovementType; quantity: number; reason?: string }

type Props = {
  admin: boolean
  // promesse rejetée en cas d'erreur (mutateAsync) : le formulaire n'est vidé qu'après un succès
  onSubmit: (values: MovementValues) => Promise<unknown>
  pending: boolean
  error: unknown
}

const FIELDS = ['type', 'quantity', 'reason'] as const

export default function MovementForm({ admin, onSubmit, pending, error }: Props) {
  const [form] = Form.useForm<MovementValues>()
  const adjustment = Form.useWatch('type', form) === 'ADJUSTMENT'
  const alert = useApiFormErrors(form, error, FIELDS)

  const types = [
    { value: 'IN', label: 'Entrée' },
    { value: 'OUT', label: 'Sortie' },
    ...(admin ? [{ value: 'ADJUSTMENT', label: 'Ajustement' }] : []),
  ]

  return (
    <Form<MovementValues>
      form={form}
      layout="vertical"
      initialValues={{ type: 'IN' }}
      onFinish={(values) => onSubmit(values).then(() => form.resetFields(), () => {})}
    >
      <Form.Item label="Type" name="type" rules={[{ required: true }]}>
        <Select options={types} />
      </Form.Item>
      <Form.Item label={adjustment ? 'Quantité réelle' : 'Quantité'} name="quantity" dependencies={['type']} rules={[{ required: true }, { type: 'number', min: adjustment ? 0 : 1 }]}>
        <InputNumber min={adjustment ? 0 : 1} precision={0} />
      </Form.Item>
      <Form.Item label="Motif" name="reason" dependencies={['type']} rules={[{ required: adjustment }]}>
        <Input />
      </Form.Item>
      {alert && <Form.Item><Alert type="error" showIcon title={alert} className="error" /></Form.Item>}
      <Button type="primary" htmlType="submit" loading={pending}>Enregistrer</Button>
    </Form>
  )
}
