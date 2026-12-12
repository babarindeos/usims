import { naira } from './shared'

/** A labelled value in a definition grid. */
export function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-xs font-medium uppercase tracking-wide text-muted">{label}</dt>
      <dd className="mt-0.5 text-sm">{children}</dd>
    </div>
  )
}

/** Simple horizontal bars for a breakdown table: label, bar, amount. */
export function Bars({ rows, empty }: { rows: { label: string; amount: number }[]; empty: string }) {
  if (!rows.length) return <p className="text-sm text-muted">{empty}</p>
  const max = Math.max(...rows.map(r => r.amount), 1)
  return (
    <ul className="space-y-2">
      {rows.map(r => (
        <li key={r.label} className="grid grid-cols-[8rem_1fr_auto] items-center gap-3 text-sm">
          <span className="truncate" title={r.label}>{r.label}</span>
          <span className="h-2 rounded bg-canvas"><span className="block h-2 rounded bg-brand" style={{ width: `${Math.max((r.amount / max) * 100, 1)}%` }} /></span>
          <span className="tabular-nums">{naira(r.amount)}</span>
        </li>
      ))}
    </ul>
  )
}
