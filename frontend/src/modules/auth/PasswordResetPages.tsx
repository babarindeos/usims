import { useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Button, ErrorNotice, TextField } from '../../design-system'
import { api, ApiError } from '../../lib/api'

function Frame({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="flex min-h-full items-center justify-center p-4">
      <div className="w-full max-w-sm">
        <h1 className="mb-4 text-center text-xl font-semibold">{title}</h1>
        <div className="space-y-4 rounded-lg border border-line bg-surface p-6">{children}</div>
        <p className="mt-4 text-center text-sm"><Link to="/login" className="text-brand">Back to sign in</Link></p>
      </div>
    </div>
  )
}

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [sent, setSent] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)
  async function submit(e: FormEvent) {
    e.preventDefault(); setBusy(true); setError(null)
    try { setSent((await api<{ status: string }>('/auth/password/forgot', { method: 'POST', body: { email } })).status) } catch (err) { setError(err) } finally { setBusy(false) }
  }
  return (
    <Frame title="Reset your password">
      {sent ? <p role="status" className="text-sm">{sent} Check your inbox and spam folder. The link expires in an hour.</p> : (
        <form onSubmit={submit} className="space-y-4">
          <p className="text-sm text-muted">Enter the email address you sign in with. If you sign in through your institution account, reset your password there instead.</p>
          <ErrorNotice error={error} />
          <TextField label="Email" type="email" autoComplete="username" required value={email} onChange={e => setEmail(e.target.value)} />
          <Button type="submit" busy={busy} className="w-full">Send reset link</Button>
        </form>
      )}
    </Frame>
  )
}

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)
  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''
  async function submit(e: FormEvent) {
    e.preventDefault(); setBusy(true); setError(null)
    try {
      await api('/auth/password/reset', { method: 'POST', body: { token, email, password, password_confirmation: confirmation } })
      navigate('/login?reset=1')
    } catch (err) {
      setError(err instanceof ApiError ? new Error(err.fieldError('token') ?? err.fieldError('password') ?? err.message) : err)
    } finally { setBusy(false) }
  }
  if (!token || !email) return <Frame title="Reset your password"><p className="text-sm">This link is incomplete. <Link className="text-brand" to="/forgot-password">Ask for a new one.</Link></p></Frame>
  return (
    <Frame title="Choose a new password">
      <form onSubmit={submit} className="space-y-4">
        <p className="text-sm text-muted">For {email}. Use at least 10 characters with upper and lower case letters and a number.</p>
        <ErrorNotice error={error} />
        <TextField label="New password" type="password" autoComplete="new-password" required value={password} onChange={e => setPassword(e.target.value)} />
        <TextField label="Confirm new password" type="password" autoComplete="new-password" required value={confirmation} onChange={e => setConfirmation(e.target.value)} />
        <Button type="submit" busy={busy} className="w-full">Change password</Button>
      </form>
    </Frame>
  )
}
