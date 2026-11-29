import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { useAuth } from '../../app/auth'
import { useBranding } from '../../app/branding'
import { Button, ErrorNotice, TextField } from '../../design-system'
import { api, ApiError } from '../../lib/api'

const SSO_ERRORS: Record<string, string> = {
  no_account: 'Your institutional account is not linked to a USIMS account yet. Ask the ICT office to create one with the same email address.',
  email_not_verified: 'The identity provider did not confirm your email address, so USIMS cannot match your account.',
  account_suspended: 'Your USIMS account is suspended. Contact the ICT office.',
  account_disabled: 'Your USIMS account is disabled. Contact the ICT office.',
  invalid_state: 'The sign-in link expired or was used twice. Please try again.',
  provider_refused: 'Sign-in was cancelled or refused by the identity provider.',
  provider_unreachable: 'The institutional sign-in service cannot be reached right now. Try again or use your password.',
  sign_in_failed: 'Institutional sign-in failed. Please try again.',
}

export function LoginPage() {
  const { user, signIn } = useAuth()
  const branding = useBranding()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<unknown>(null)
  const [busy, setBusy] = useState(false)
  const sso = useQuery({ queryKey: ['oidc'], queryFn: () => api<{ data: { enabled: boolean; label: string | null } }>('/auth/oidc').then(r => r.data), staleTime: 300_000 })
  const ssoError = params.get('sso_error')

  if (user) return <Navigate to="/" replace />

  async function submit(e: FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      await signIn(email, password)
      navigate('/')
    } catch (err) {
      setError(err instanceof ApiError ? new Error(err.fieldError('email') ?? err.message) : err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex min-h-full items-center justify-center p-4">
      <div className="w-full max-w-sm">
        <div className="mb-6 text-center">
          <div className="mx-auto mb-3 h-12 w-12 rounded-lg bg-brand" aria-hidden />
          <h1 className="text-xl font-semibold">{branding?.portal_title ?? 'USIMS'}</h1>
          <p className="text-sm text-muted">{branding?.institution_name}</p>
        </div>
        <form onSubmit={submit} className="space-y-4 rounded-lg border border-line bg-surface p-6">
          {params.get('reset') && <p role="status" className="rounded-md border border-ok/30 bg-ok/5 px-3 py-2 text-sm text-ok">Your password has been changed. Sign in with the new password.</p>}
          {params.get('verified') && <p role="status" className="rounded-md border border-ok/30 bg-ok/5 px-3 py-2 text-sm text-ok">Your email is verified. Sign in to continue your application.</p>}
          {ssoError && <p role="alert" className="rounded-md border border-bad/30 bg-bad/5 px-3 py-2 text-sm text-bad">{SSO_ERRORS[ssoError] ?? SSO_ERRORS.sign_in_failed}</p>}
          {sso.data?.enabled && (
            <>
              <a href="/auth/oidc/redirect" className="flex w-full items-center justify-center rounded-md bg-brand px-4 py-2 text-sm font-medium text-white hover:opacity-90">{sso.data.label || 'Sign in with your institution account'}</a>
              <p className="text-center text-xs text-muted">or use your USIMS password</p>
            </>
          )}
          <ErrorNotice error={error} />
          <TextField label="Email" type="email" autoComplete="username" required value={email} onChange={e => setEmail(e.target.value)} />
          <TextField label="Password" type="password" autoComplete="current-password" required value={password} onChange={e => setPassword(e.target.value)} />
          <Button type="submit" busy={busy} variant={sso.data?.enabled ? 'secondary' : 'primary'} className="w-full">Sign in</Button>
          <p className="text-center text-sm"><Link to="/forgot-password" className="text-brand">Forgot your password?</Link></p>
        </form>
        <p className="mt-4 text-center text-sm text-muted">Applying for admission? <Link to="/register" className="font-medium text-brand">Create an applicant account</Link></p>
      </div>
    </div>
  )
}
