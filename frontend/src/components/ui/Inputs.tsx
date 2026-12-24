import { useId, type ComponentProps, type ReactNode } from 'react'

// Gaya sama dengan Field (input teks), untuk textarea dan select di form admin/komunitas.
const base = 'w-full rounded-2xl border-2 bg-white px-4 text-leaf transition-colors placeholder:text-leaf/50 focus:border-leaf focus:bg-zest-soft/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-leaf/30'

function Wrap({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
  return (
    <div>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold">{label}</label>
      {children}
      {error && <p id={`${id}-err`} role="alert" className="mt-1.5 text-sm text-red-700">{error}</p>}
    </div>
  )
}

export function Area({ label, error, className = '', ...rest }: ComponentProps<'textarea'> & { label: string; error?: string }) {
  const id = useId()
  return (
    <Wrap id={id} label={label} error={error}>
      <textarea {...rest} id={id} rows={rest.rows ?? 3} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-err` : undefined} className={`${base} py-3 ${error ? 'border-red-700' : 'border-leaf/30'} ${className}`} />
    </Wrap>
  )
}

export function Select({ label, error, className = '', children, ...rest }: ComponentProps<'select'> & { label: string; error?: string }) {
  const id = useId()
  return (
    <Wrap id={id} label={label} error={error}>
      <select {...rest} id={id} aria-invalid={error ? true : undefined} aria-describedby={error ? `${id}-err` : undefined} className={`${base} h-12 ${error ? 'border-red-700' : 'border-leaf/30'} ${className}`}>
        {children}
      </select>
    </Wrap>
  )
}
