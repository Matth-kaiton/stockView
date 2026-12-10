import { Alert, Button, Form, Input } from 'antd'
import { useApiFormErrors } from '../../formErrors'

type Values = { name: string }
type Props = { onSubmit: (name: string) => Promise<unknown>; pending: boolean; error: unknown }

const FIELDS = ['name'] as const

export default function CategoryCreateForm({ onSubmit, pending, error }: Props) {
  const [form] = Form.useForm<Values>()
  const alert = useApiFormErrors(form, error, FIELDS)

  return (
    <Form<Values> form={form} layout="inline" onFinish={(v) => onSubmit(v.name).then(() => form.resetFields(), () => {})}>
      <Form.Item label="Nouvelle catégorie" name="name" rules={[{ required: true }]}>
        <Input />
      </Form.Item>
      <Button type="primary" htmlType="submit" loading={pending}>Ajouter</Button>
      {alert && <Alert type="error" showIcon title={alert} className="error" />}
    </Form>
  )
}
