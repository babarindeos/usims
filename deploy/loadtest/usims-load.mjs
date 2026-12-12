#!/usr/bin/env node
// Read-only load test for a USIMS staging copy. Node 22, no packages needed.
//
//   node deploy/loadtest/usims-load.mjs --base https://usims-staging.example.edu \
//        --accounts accounts.csv --users 200 --duration 600 --confirm-staging
//
// accounts.csv: one "email,password" per line, for test accounts that exist on the staging copy.
// Each virtual user signs in once (paced by --login-rate per minute, to stay under the sign-in
// limits), then reads the pages a student opens in registration week, pausing 1 to 3 seconds
// between requests. It never submits anything. Results are measured, never estimated: the report
// is printed and written to loadtest-<timestamp>.json. See docs/OPERATIONS.md, "Load testing".
import { readFileSync, writeFileSync } from 'node:fs'

const args = Object.fromEntries(process.argv.slice(2).reduce((acc, a, i, all) => {
  if (a.startsWith('--')) acc.push([a.slice(2), all[i + 1] && !all[i + 1].startsWith('--') ? all[i + 1] : true])
  return acc
}, []))
const base = String(args.base ?? '').replace(/\/$/, '')
const users = Number(args.users ?? 20)
const duration = Number(args.duration ?? 120) * 1000
const loginRate = Number(args['login-rate'] ?? 25)
const timeout = Number(args.timeout ?? 30) * 1000
if (!base || !args.accounts || args['confirm-staging'] !== true) {
  console.error('Usage: usims-load.mjs --base <staging URL> --accounts <file.csv> [--users 20] [--duration 120] [--login-rate 25] [--timeout 30] --confirm-staging')
  console.error('Run it only against a staging copy you are responsible for, never production.')
  process.exit(2)
}
const accounts = readFileSync(args.accounts, 'utf8').split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#')).map(l => {
  const [email, ...rest] = l.split(',')
  return { email: email.trim(), password: rest.join(',').trim() }
})
if (accounts.length === 0) { console.error('No accounts in ' + args.accounts); process.exit(2) }

// What a student opens in registration week, weighted by how often.
const MIX = [
  ['auth/me', 2], ['my/registration', 5], ['my/finance', 3], ['notifications', 2], ['my/results', 1], ['my/exams', 1],
]
const bag = MIX.flatMap(([path, weight]) => Array(weight).fill(path))

const samples = new Map() // label -> { ms: number[], errors: Map<string, number> }
const record = (label, ms, outcome) => {
  const s = samples.get(label) ?? { ms: [], errors: new Map() }
  if (outcome === 'ok') s.ms.push(ms)
  else s.errors.set(outcome, (s.errors.get(outcome) ?? 0) + 1)
  samples.set(label, s)
}

class Session {
  jar = new Map()
  cookieHeader() { return [...this.jar].map(([k, v]) => `${k}=${v}`).join('; ') }
  take(res) {
    for (const c of res.headers.getSetCookie?.() ?? []) {
      const [pair] = c.split(';')
      const at = pair.indexOf('=')
      this.jar.set(pair.slice(0, at).trim(), pair.slice(at + 1).trim())
    }
  }
  async request(method, path, label, body) {
    const headers = { Accept: 'application/json', Origin: base, Referer: base + '/', Cookie: this.cookieHeader() }
    const xsrf = this.jar.get('XSRF-TOKEN')
    if (xsrf) headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf)
    if (body) headers['Content-Type'] = 'application/json'
    const started = performance.now()
    try {
      const res = await fetch(base + path, { method, headers, body: body && JSON.stringify(body), redirect: 'manual', signal: AbortSignal.timeout(timeout) })
      this.take(res)
      await res.arrayBuffer()
      const ms = performance.now() - started
      record(label, ms, res.ok ? 'ok' : `HTTP ${res.status}`)
      return res.ok
    } catch (e) {
      record(label, performance.now() - started, e.name === 'TimeoutError' ? 'timeout' : 'network error')
      return false
    }
  }
}

const sleep = ms => new Promise(r => setTimeout(r, ms))
const deadline = Date.now() + duration
let signedIn = 0
let signInFailed = 0

async function virtualUser(n) {
  await sleep((n * 60_000) / loginRate) // pace sign-ins
  if (Date.now() > deadline) return
  const account = accounts[n % accounts.length]
  const s = new Session()
  await s.request('GET', '/sanctum/csrf-cookie', 'sign in: csrf cookie')
  if (!(await s.request('POST', '/api/v1/auth/login', 'sign in', { email: account.email, password: account.password }))) { signInFailed++; return }
  signedIn++
  while (Date.now() < deadline) {
    const path = bag[Math.floor(Math.random() * bag.length)]
    await s.request('GET', '/api/v1/' + path, path)
    await sleep(1000 + Math.random() * 2000)
  }
}

const pct = (sorted, p) => (sorted.length ? sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)] : null)
const started = new Date()
console.log(`USIMS load test: ${users} users against ${base} for ${duration / 1000}s (sign-ins paced at ${loginRate}/min)`)
const ticker = setInterval(() => console.log(`  ${Math.round((deadline - Date.now()) / 1000)}s left, ${signedIn} signed in, ${signInFailed} sign-ins failed`), 15_000)
await Promise.all(Array.from({ length: users }, (_, n) => virtualUser(n)))
clearInterval(ticker)
const elapsed = (Date.now() - started.getTime()) / 1000

const rows = [...samples].map(([label, s]) => {
  const sorted = [...s.ms].sort((a, b) => a - b)
  const errors = [...s.errors.values()].reduce((a, b) => a + b, 0)
  const round = v => (v === null ? null : Math.round(v))
  return { label, ok: sorted.length, errors, error_kinds: Object.fromEntries(s.errors), p50_ms: round(pct(sorted, 50)), p95_ms: round(pct(sorted, 95)), p99_ms: round(pct(sorted, 99)), max_ms: round(sorted.at(-1) ?? null) }
})
const total = rows.reduce((a, r) => a + r.ok + r.errors, 0)
const totalErrors = rows.reduce((a, r) => a + r.errors, 0)
const report = {
  base, started_at: started.toISOString(), seconds: Math.round(elapsed), users, signed_in: signedIn, sign_ins_failed: signInFailed,
  requests: total, requests_per_second: Number((total / elapsed).toFixed(1)), error_rate: total ? Number((totalErrors / total).toFixed(4)) : 0, endpoints: rows,
}
console.table(rows.map(({ error_kinds: _e, ...r }) => r))
console.log(`${total} requests in ${Math.round(elapsed)}s (${report.requests_per_second}/s), error rate ${(report.error_rate * 100).toFixed(2)}%`)
const file = `loadtest-${started.toISOString().replace(/[:.]/g, '-')}.json`
writeFileSync(file, JSON.stringify(report, null, 2))
console.log('Written to ' + file)
process.exit(totalErrors > 0 ? 1 : 0)
