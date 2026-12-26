import { useRef, useState } from 'react'
import { gsap, ScrollTrigger, useMotion } from '../../lib/motion'

const items = ['Pilah sampah', 'Misi harian', 'Jaga streak', 'Naik level', 'Tukar reward', 'Tumbuhkan tanaman']

export default function Marquee() {
  const ref = useRef<HTMLDivElement>(null)
  const tweenRef = useRef<gsap.core.Tween | null>(null)
  const pausedRef = useRef(false)
  const [paused, setPaused] = useState(false)

  useMotion(ref, () => {
    const tw = gsap.to('.track', { xPercent: -50, duration: 40, ease: 'none', repeat: -1 })
    tweenRef.current = tw
    let settleTimer: ReturnType<typeof setTimeout> | null = null

    ScrollTrigger.create({
      start: 0,
      end: 'max',
      onUpdate: (self) => {
        if (pausedRef.current) return
        const boost = Math.min(Math.abs(self.getVelocity()) / 250, 5)
        gsap.to(tw, { timeScale: self.direction * (1 + boost), duration: 0.2, overwrite: true })
        if (settleTimer) clearTimeout(settleTimer)
        settleTimer = setTimeout(() => {
          if (!pausedRef.current) gsap.to(tw, { timeScale: self.direction, duration: 0.8, overwrite: true })
        }, 120)
      },
    })

    return () => {
      if (settleTimer) clearTimeout(settleTimer)
      tweenRef.current = null
    }
  })

  const togglePause = () => {
    const next = !paused
    pausedRef.current = next
    setPaused(next)
    if (tweenRef.current) {
      if (next) tweenRef.current.pause()
      else tweenRef.current.play()
    }
  }

  const row = (key: string) => (
    <ul key={key} aria-hidden="true" className="flex shrink-0 gap-3 pr-3">
      {items.map((t, i) => (
        <li
          key={t}
          className={`rounded-full border-2 border-leaf px-6 py-2 font-display text-lg font-extrabold whitespace-nowrap ${
            i % 2 ? 'bg-leaf text-zest' : 'bg-white text-leaf'
          }`}
        >
          {t}
        </li>
      ))}
    </ul>
  )

  return (
    <div ref={ref} className="relative overflow-hidden border-y-2 border-leaf bg-zest py-5 select-none">
      <div className="track flex w-max">{['a', 'b', 'c', 'd'].map(row)}</div>
      <button
        type="button"
        onClick={togglePause}
        aria-pressed={paused}
        aria-label={paused ? 'Jalankan pita teks bergerak' : 'Jeda pita teks bergerak'}
        className="absolute top-1/2 right-3 z-10 flex min-h-11 min-w-11 -translate-y-1/2 items-center justify-center rounded-full border-2 border-leaf bg-white px-3 text-xs font-bold text-leaf shadow-[2px_2px_0_0_var(--color-leaf)] hover:bg-zest-soft motion-reduce:hidden"
      >
        {paused ? 'Putar' : 'Jeda'}
      </button>
    </div>
  )
}
