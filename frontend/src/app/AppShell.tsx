import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import CursorFollower from '../components/CursorFollower'
import Icon, { type IconName } from '../components/Icon'
import { ToastHost } from '../components/ui/Toast'
import { useAuthStore } from '../features/auth/store'

type NavItem = readonly [to: string, label: string, icon: IconName]
const NAV = {
  user: [
    ['/dashboard', 'Dashboard', 'home'],
    ['/challenges', 'Misi', 'target'],
    ['/scan', 'Scan', 'camera'],
    ['/levels', 'Level', 'star'],
    ['/rewards', 'Reward', 'gift'],
    ['/community', 'Komunitas', 'users'],
    ['/leaderboard', 'Peringkat', 'trophy'],
    ['/profile', 'Profil', 'user'],
  ],
  admin: [
    ['/admin/dashboard', 'Statistik', 'chart'],
    ['/admin/challenges', 'Tantangan', 'target'],
    ['/admin/rewards', 'Reward', 'gift'],
    ['/admin/community', 'Komunitas', 'users'],
    ['/profile', 'Profil', 'user'],
  ],
} as const satisfies Record<string, readonly NavItem[]>

// Menu bawah di layar kecil hanya muat 5 slot: sisanya masuk ke "Lainnya".
const SLOTS = 5

function Brand() {
  return (
    <Link to="/" className="flex items-center gap-2 font-display text-xl font-extrabold tracking-tight">
      <svg viewBox="0 0 24 24" className="size-7 text-leaf" fill="currentColor" aria-hidden="true">
        <path d="M20 4C9 4 4 9.5 4 15c0 1.7.5 3.2 1.4 4.4C7 14 11 10.5 16 9c-4 2.5-7 6-8.4 11.2.8.5 1.6.8 2.5.8 6.3 0 10-6 9.9-17z" />
      </svg>
      EcoHabbit
    </Link>
  )
}

/**
 * Kerangka halaman setelah login. Pindah menu memakai tautan biasa, jadi RouteTransition global yang menangani:
 * panel naik dari bawah dengan nama menu tujuan, lalu isi halaman baru masuk berurutan dari bawah (kelas `rise`).
 * Layar kecil (aplikasi mobile): menu bawah + lembar "Lainnya", dan area aman notch/gesture bar ikut dihitung.
 */
export default function AppShell() {
  const user = useAuthStore((s) => s.user)
  const logout = useAuthStore((s) => s.logout)
  const [sheet, setSheet] = useState(false)
  const { pathname } = useLocation()

  useEffect(() => setSheet(false), [pathname])
  useEffect(() => {
    if (!sheet) return
    const esc = (e: KeyboardEvent) => e.key === 'Escape' && setSheet(false)
    document.addEventListener('keydown', esc)
    return () => document.removeEventListener('keydown', esc)
  }, [sheet])

  if (!user) return null
  const items: readonly NavItem[] = NAV[user.role]
  const overflow = items.length > SLOTS
  const bar = overflow ? items.slice(0, SLOTS - 1) : items
  const more = overflow ? items.slice(SLOTS - 1) : []
  const moreActive = more.some(([to]) => to === pathname)

  const link = ({ isActive }: { isActive: boolean }) =>
    `group flex min-h-11 items-center gap-3 rounded-full border-2 px-4 font-semibold transition-[background-color,translate] duration-200 ${isActive ? 'border-leaf bg-leaf text-white' : 'border-transparent hover:translate-x-1 hover:bg-zest-soft'}`

  return (
    <div className="theme-light min-h-dvh bg-paper text-leaf lg:pl-64">
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col overflow-y-auto border-r-2 border-leaf bg-white p-5 lg:flex">
        <Brand />
        <nav aria-label="Menu utama" className="mt-10 flex flex-1 flex-col gap-2">
          {items.map(([to, label, icon]) => (
            <NavLink key={to} to={to} end className={link}>
              <Icon name={icon} className="size-5 transition-transform duration-200 group-hover:scale-125 group-hover:-rotate-6" /> {label}
            </NavLink>
          ))}
        </nav>
        <div className="mt-4 rounded-3xl border-2 border-leaf bg-zest p-4">
          <p className="truncate font-display font-bold">{user.name}</p>
          <p className="truncate text-xs">{user.role === 'admin' ? 'Admin' : user.email}</p>
          <button type="button" onClick={() => void logout()} className="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-full border-2 border-leaf bg-white font-semibold transition-colors hover:bg-zest-soft">
            <Icon name="logout" className="size-4" /> Keluar
          </button>
        </div>
      </aside>

      <header className="sticky top-0 z-40 flex items-center justify-between border-b-2 border-leaf bg-white/90 px-5 pt-[calc(0.75rem+env(safe-area-inset-top))] pb-3 backdrop-blur-xl lg:hidden">
        <Brand />
        <button type="button" onClick={() => void logout()} aria-label="Keluar" className="flex size-11 items-center justify-center rounded-full border-2 border-leaf transition-colors hover:bg-zest-soft">
          <Icon name="logout" />
        </button>
      </header>

      <main className="mx-auto max-w-6xl px-5 pt-8 pb-[calc(8rem+env(safe-area-inset-bottom))] lg:px-10 lg:pt-12 lg:pb-16">
        <Outlet />
      </main>

      {sheet && (
        <div className="fixed inset-0 z-[45] lg:hidden" onClick={() => setSheet(false)}>
          <div className="absolute inset-0 bg-ink/50" />
          <div role="dialog" aria-modal="true" aria-label="Menu lainnya" onClick={(e) => e.stopPropagation()} className="anim-rise absolute inset-x-3 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] rounded-3xl border-2 border-leaf bg-white p-3 shadow-[6px_6px_0_0_var(--color-zest)]">
            {more.map(([to, label, icon]) => (
              <NavLink key={to} to={to} end className={({ isActive }) => `flex min-h-12 items-center gap-3 rounded-2xl px-4 font-semibold ${isActive ? 'bg-leaf text-white' : 'active:bg-zest-soft'}`}>
                <Icon name={icon} /> {label}
              </NavLink>
            ))}
            <button type="button" onClick={() => void logout()} className="flex min-h-12 w-full items-center gap-3 rounded-2xl px-4 font-semibold active:bg-zest-soft">
              <Icon name="logout" /> Keluar
            </button>
          </div>
        </div>
      )}

      <nav aria-label="Menu utama" className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-50 flex justify-around rounded-full border-2 border-leaf bg-white p-1.5 shadow-[4px_4px_0_0_var(--color-leaf)] lg:hidden">
        {bar.map(([to, label, icon]) => (
          <NavLink key={to} to={to} end className={({ isActive }) => `flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center rounded-full px-1 text-[0.68rem] font-bold transition-[background-color,scale] duration-150 active:scale-90 sm:text-[0.7rem] ${isActive ? 'bg-leaf text-white' : ''}`}>
            <Icon name={icon} className="size-5" />
            <span className="truncate max-w-full">{label}</span>
          </NavLink>
        ))}
        {overflow && (
          <button type="button" aria-expanded={sheet} onClick={() => setSheet((v) => !v)} className={`flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center rounded-full px-1 text-[0.68rem] font-bold transition-[background-color,scale] duration-150 active:scale-90 sm:text-[0.7rem] ${moreActive || sheet ? 'bg-leaf text-white' : ''}`}>
            <Icon name="more" className="size-5" />
            Lainnya
          </button>
        )}
      </nav>
      <ToastHost />
      <CursorFollower />
    </div>
  )
}
