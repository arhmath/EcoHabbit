import { useEffect, useRef } from 'react'
import { canHover, gsap } from '../lib/motion'

// Elemen yang membuat kursor membesar. Beri `data-cursor="Teks"` pada elemen mana pun untuk menampilkan label di dalam kursor.
const HIT = 'a[href], button:not(:disabled), [role="button"], label[for], select, summary, [data-cursor]'

/**
 * Cincin yang mengikuti kursor dengan sedikit jeda. Di atas tombol dan tautan cincin membesar (dan menampilkan label bila ada),
 * saat klik cincin menyusut. Hanya aktif di perangkat dengan mouse; di layar sentuh (versi aplikasi) tidak dirender sama sekali.
 */
export default function CursorFollower() {
  const pos = useRef<HTMLDivElement>(null)
  const ring = useRef<HTMLDivElement>(null)
  const label = useRef<HTMLSpanElement>(null)

  useEffect(() => {
    if (!canHover()) return
    const root = pos.current!
    const disc = ring.current!
    const txt = label.current!
    const canTop = typeof root.showPopover === 'function'
    gsap.set(root, { autoAlpha: 0 })
    gsap.set(disc, { xPercent: -50, yPercent: -50, width: 28, height: 28 })
    const x = gsap.quickTo(root, 'x', { duration: 0.35, ease: 'power3' })
    const y = gsap.quickTo(root, 'y', { duration: 0.35, ease: 'power3' })
    let visible = false
    let topDialog: Element | null = null

    // Modal <dialog> memakai top layer browser; kursor ikut dinaikkan ke top layer agar tidak tertutup.
    const lift = () => {
      if (!canTop) return
      const dlg = document.querySelector('dialog:modal')
      if (dlg === topDialog && root.matches(':popover-open')) return
      topDialog = dlg
      if (root.matches(':popover-open')) root.hidePopover()
      root.showPopover()
    }
    if (canTop) root.showPopover()

    const grow = (target: Element | null) => {
      const hit = target?.closest<HTMLElement>(HIT)
      const text = hit?.dataset.cursor ?? ''
      txt.textContent = text
      gsap.to(disc, {
        width: text ? 88 : hit ? 56 : 28,
        height: text ? 88 : hit ? 56 : 28,
        backgroundColor: hit ? 'rgba(198,242,107,0.55)' : 'rgba(198,242,107,0)',
        duration: 0.35,
        ease: 'power3.out',
        overwrite: 'auto',
      })
    }

    const move = (e: PointerEvent) => {
      if (e.pointerType !== 'mouse') return
      x(e.clientX)
      y(e.clientY)
      if (!visible) {
        visible = true
        gsap.set(root, { x: e.clientX, y: e.clientY })
        gsap.to(root, { autoAlpha: 1, duration: 0.25 })
      }
      lift()
    }
    const over = (e: PointerEvent) => grow(e.target as Element)
    const down = () => gsap.to(disc, { scale: 0.8, duration: 0.15 })
    const up = () => gsap.to(disc, { scale: 1, duration: 0.3, ease: 'back.out(3)' })
    const leave = () => {
      visible = false
      gsap.to(root, { autoAlpha: 0, duration: 0.2 })
    }

    document.addEventListener('pointermove', move)
    document.addEventListener('pointerover', over)
    document.addEventListener('pointerdown', down)
    document.addEventListener('pointerup', up)
    document.documentElement.addEventListener('pointerleave', leave)
    return () => {
      document.removeEventListener('pointermove', move)
      document.removeEventListener('pointerover', over)
      document.removeEventListener('pointerdown', down)
      document.removeEventListener('pointerup', up)
      document.documentElement.removeEventListener('pointerleave', leave)
      if (canTop && root.matches(':popover-open')) root.hidePopover()
    }
  }, [])

  return (
    <div ref={pos} popover="manual" aria-hidden="true" className="pointer-events-none fixed top-0 left-0 m-0 h-0 w-0 overflow-visible border-0 bg-transparent p-0">
      <div ref={ring} className="flex items-center justify-center rounded-full border-2 border-leaf">
        <span ref={label} className="font-display text-sm font-bold text-leaf" />
      </div>
    </div>
  )
}
