import type { ComponentProps } from 'react'
import { Link } from 'react-router-dom'
import { useMagnetic } from '../../lib/motion'

// Hover: tombol naik sedikit dengan bayangan offset, ditekan: menyusut. Ikon di dalamnya ikut membesar.
const lift = 'hover:-translate-y-0.5 active:translate-y-0 active:scale-[0.96] active:shadow-none'
const variants = {
  primary: `border-leaf bg-leaf text-white hover:bg-leaf-600 hover:shadow-[3px_3px_0_0_var(--color-zest)] ${lift}`,
  zest: `border-leaf bg-zest text-leaf hover:bg-zest-soft hover:shadow-[3px_3px_0_0_var(--color-leaf)] ${lift}`,
  ghost: `border-leaf bg-white text-leaf hover:bg-zest-soft hover:shadow-[3px_3px_0_0_var(--color-leaf)] ${lift}`,
  onleaf: `border-zest bg-zest text-leaf hover:bg-zest-soft hover:shadow-[3px_3px_0_0_var(--color-white)] ${lift}`,
  outline: `border-white/60 bg-transparent text-white hover:bg-white hover:text-leaf ${lift}`,
  danger: `border-red-800 bg-red-700 text-white hover:bg-red-800 hover:shadow-[3px_3px_0_0_var(--color-red-900)] ${lift}`,
} as const
export type Variant = keyof typeof variants

// min-h-11 menjaga area sentuh minimal 44 px (NFR-05).
export const btnClass = (variant: Variant = 'primary', small = false, extra = '') =>
  `inline-flex min-h-11 items-center justify-center gap-2 rounded-full border-2 font-semibold transition-[color,background-color,box-shadow,translate,scale] duration-200 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-60 [&_svg]:transition-transform [&:hover:not(:disabled)_svg]:scale-110 ${
    small ? 'px-4 text-sm' : 'px-6'
  } ${variants[variant]} ${extra}`

interface BtnProps extends ComponentProps<'button'> {
  variant?: Variant
  small?: boolean
  loading?: boolean
}

export function Btn({ variant, small, loading, disabled, children, className = '', type = 'button', ...rest }: BtnProps) {
  const magnet = useMagnetic<HTMLButtonElement>()
  return (
    <button {...rest} ref={magnet} type={type} disabled={disabled || loading} aria-busy={loading || undefined} className={btnClass(variant, small, className)}>
      {loading && <span aria-hidden="true" className="size-4 animate-spin rounded-full border-2 border-current/30 border-t-current motion-reduce:animate-none" />}
      {children}
    </button>
  )
}

interface LinkBtnProps extends ComponentProps<typeof Link> {
  variant?: Variant
  small?: boolean
}

export function LinkBtn({ variant, small, className = '', ...rest }: LinkBtnProps) {
  const magnet = useMagnetic<HTMLAnchorElement>()
  return <Link {...rest} ref={magnet} className={btnClass(variant, small, className)} />
}
