import { Alert, Button, Form, Input } from 'antd'

export type Credentials = { email: string; password: string }

type Props = { onSubmit: (values: Credentials) => void; pending: boolean; error: string | null }

export default function LoginForm({ onSubmit, pending, error }: Props) {
  return (
    <Form<Credentials> layout="vertical" onFinish={onSubmit} requiredMark={false}>
      <Form.Item label="Email" name="email" rules={[{ required: true }, { type: 'email' }]}>
        <Input type="email" autoComplete="username" />
      </Form.Item>
      <Form.Item label="Mot de passe" name="password" rules={[{ required: true }]}>
        <Input.Password autoComplete="current-password" />
      </Form.Item>
      {error && <Form.Item><Alert type="error" showIcon title={error} /></Form.Item>}
      <Button type="primary" htmlType="submit" loading={pending} block>Se connecter</Button>
    </Form>
  )
}
