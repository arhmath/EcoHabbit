import { useEffect, useLayoutEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import type { Camera, CamStatus } from './useCamera'

export interface CamBox {
  key: string | number
  label: string
  /** [x, y, lebar, tinggi] ternormalisasi 0..1 terhadap frame video. */
  box: [number, number, number, number]
}

const PROBLEM: Partial<Record<CamStatus, { title: string; body: string; canRetry: boolean }>> = {
  denied: {
    title: 'Izin kamera ditolak',
    body: 'Fitur ini hanya bisa dipakai lewat kamera langsung. Ketuk ikon gembok di address bar, izinkan Kamera, lalu coba lagi.',
    canRetry: true,
  },
  nodevice: { title: 'Kamera tidak ditemukan', body: 'Perangkat ini tidak punya kamera yang bisa dipakai. Buka EcoHabbit dari HP atau laptop yang punya kamera.', canRetry: true },
  insecure: { title: 'Kamera butuh koneksi aman', body: 'Browser hanya mengizinkan kamera lewat HTTPS atau localhost. Buka EcoHabbit lewat alamat https://.', canRetry: false },
  error: { title: 'Kamera belum bisa dinyalakan', body: 'Pastikan kamera tidak dipakai aplikasi lain, lalu coba lagi.', canRetry: true },
}

/** Ukuran elemen, dipakai untuk memetakan kotak deteksi ke layar. */
function useSize<T extends HTMLElement>() {
  const ref = useRef<T>(null)
  const [size, setSize] = useState({ w: 0, h: 0 })
  useLayoutEffect(() => {
    const el = ref.current!
    const ro = new ResizeObserver(() => setSize({ w: el.clientWidth, h: el.clientHeight }))
    ro.observe(el)
    setSize({ w: el.clientWidth, h: el.clientHeight })
    return () => ro.disconnect()
  }, [])
  return [ref, size] as const
}

interface Props {
  cam: Camera
  title: string
  /** Petunjuk singkat di bawah judul. */
  hint?: ReactNode
  onClose: () => void
  /** Tombol rana ditekan. Jika `controls` diisi, tombol rana digantikan olehnya. */
  onShutter?: () => void
  busy?: boolean
  shutterLabel?: string
  boxes?: CamBox[]
  /** Konten di atas tombol rana (mis. ringkasan deteksi). */
  above?: ReactNode
  /** Mengganti seluruh area kontrol bawah (mis. panel hasil atau konfirmasi foto). */
  controls?: ReactNode
  /** Tampilkan bingkai bidik. */
  frame?: boolean
  /** URL foto hasil jepretan; bila ada, ditampilkan membeku di atas video sebagai pratinjau. */
  freezeSrc?: string
}

/**
 * Halaman kamera buatan sendiri (bukan UI kamera bawaan perangkat): video langsung layar penuh, bidikan, kotak deteksi,
 * tombol rana besar, dan kondisi izin/galat. Dirender lewat portal agar menutup sidebar dan menu bawah.
 */
export default function CameraShell({ cam, title, hint, onClose, onShutter, busy, shutterLabel = 'Ambil foto', boxes = [], above, controls, frame = true, freezeSrc }: Props) {
  const [stage, size] = useSize<HTMLDivElement>()
  const dialogRef = useRef<HTMLDivElement>(null)
  const closeBtnRef = useRef<HTMLButtonElement>(null)
  const flashTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [flash, setFlash] = useState(false)
  const mirror = cam.facing === 'user'

  useEffect(() => {
    const prevOverflow = document.body.style.overflow
    const prevActive = document.activeElement as HTMLElement | null
    document.body.style.overflow = 'hidden'
    closeBtnRef.current?.focus()

    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        onClose()
        return
      }
      if (e.key === 'Tab' && dialogRef.current) {
        const focusables = Array.from(
          dialogRef.current.querySelectorAll<HTMLElement>('button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'),
        )
        if (focusables.length === 0) return
        const first = focusables[0]
        const last = focusables[focusables.length - 1]
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault()
          last.focus()
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault()
          first.focus()
        }
      }
    }
    window.addEventListener('keydown', onKey)
    return () => {
      if (flashTimerRef.current) clearTimeout(flashTimerRef.current)
      document.body.style.overflow = prevOverflow
      window.removeEventListener('keydown', onKey)
      prevActive?.focus?.()
    }
  }, [onClose])

  const place = (b: CamBox['box']): CSSProperties => {
    if (!cam.dims || !size.w) return { display: 'none' }
    const s = Math.max(size.w / cam.dims.w, size.h / cam.dims.h)
    const ox = (size.w - cam.dims.w * s) / 2
    const oy = (size.h - cam.dims.h * s) / 2
    const width = b[2] * cam.dims.w * s
    const left = ox + b[0] * cam.dims.w * s
    return { left: mirror ? size.w - left - width : left, top: oy + b[1] * cam.dims.h * s, width, height: b[3] * cam.dims.h * s }
  }

  const shoot = () => {
    setFlash(true)
    if (flashTimerRef.current) clearTimeout(flashTimerRef.current)
    flashTimerRef.current = setTimeout(() => setFlash(false), 160)
    onShutter?.()
  }

  const problem = PROBLEM[cam.status]

  return createPortal(
    <div ref={dialogRef} data-camera-open="true" role="dialog" aria-modal="true" aria-label={title} className="theme-light fixed inset-0 z-[70] flex flex-col bg-ink text-white">
      <div ref={stage} className="absolute inset-0 overflow-hidden">
        <video ref={cam.videoRef} width={cam.dims?.w ?? 1280} height={cam.dims?.h ?? 720} onLoadedMetadata={cam.onMetadata} playsInline muted autoPlay aria-label="Tampilan kamera langsung" className="absolute inset-0 size-full object-cover" style={mirror ? { transform: 'scaleX(-1)' } : undefined} />
        {freezeSrc && <img src={freezeSrc} width={cam.dims?.w ?? 1280} height={cam.dims?.h ?? 720} alt="Pratinjau foto yang baru diambil" className="absolute inset-0 size-full object-cover" style={mirror ? { transform: 'scaleX(-1)' } : undefined} />}
        {boxes.map((b) => (
          <div key={b.key} aria-hidden="true" className="pointer-events-none absolute rounded-xl border-2 border-zest shadow-[0_0_0_2px_rgba(5,31,32,0.55)] transition-[left,top,width,height] duration-500 ease-out" style={place(b.box)}>
            <span className="absolute -top-0.5 left-2 -translate-y-full rounded-full border-2 border-leaf bg-zest px-2.5 py-0.5 text-xs font-bold whitespace-nowrap text-leaf">{b.label}</span>
          </div>
        ))}
      </div>

      {frame && cam.status === 'ready' && (
        <div aria-hidden="true" className="pointer-events-none absolute inset-x-8 top-[22%] bottom-[34%] mx-auto max-w-md sm:bottom-[30%]">
          {['top-0 left-0 border-t-4 border-l-4 rounded-tl-3xl', 'top-0 right-0 border-t-4 border-r-4 rounded-tr-3xl', 'bottom-0 left-0 border-b-4 border-l-4 rounded-bl-3xl', 'bottom-0 right-0 border-b-4 border-r-4 rounded-br-3xl'].map((c) => (
            <span key={c} className={`absolute size-10 border-zest/90 ${c}`} />
          ))}
        </div>
      )}

      <div aria-hidden="true" className={`pointer-events-none absolute inset-0 bg-white transition-opacity duration-150 ${flash ? 'opacity-70' : 'opacity-0'}`} />

      {/* Bar atas */}
      <div className="relative z-10 bg-gradient-to-b from-ink/85 to-transparent px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-10">
        <div className="mx-auto flex max-w-xl items-center justify-between gap-3">
          <button ref={closeBtnRef} type="button" onClick={onClose} aria-label="Tutup kamera" className="flex size-12 shrink-0 items-center justify-center rounded-full border-2 border-leaf bg-white text-leaf shadow-[3px_3px_0_0_var(--color-zest)] hover:bg-zest-soft">
            <Icon name="x" />
          </button>
          <p className="truncate rounded-full border-2 border-zest bg-leaf px-4 py-2 font-display text-sm font-bold text-zest">{title}</p>
          {cam.canFlip ? (
            <button type="button" onClick={cam.flip} aria-label="Balik kamera depan atau belakang" className="flex size-12 shrink-0 items-center justify-center rounded-full border-2 border-leaf bg-white text-leaf shadow-[3px_3px_0_0_var(--color-zest)] hover:bg-zest-soft">
              <Icon name="refresh" />
            </button>
          ) : (
            <span className="size-12 shrink-0" />
          )}
        </div>
        {hint && cam.status === 'ready' && <p role="status" className="mx-auto mt-4 max-w-sm rounded-2xl bg-ink/70 px-4 py-2 text-center text-sm font-semibold backdrop-blur">{hint}</p>}
      </div>

      {/* Kondisi kamera belum siap */}
      {cam.status === 'starting' && (
        <div role="status" className="relative z-10 m-auto flex flex-col items-center gap-3 px-6 text-center">
          <span aria-hidden="true" className="size-10 animate-spin rounded-full border-4 border-zest/30 border-t-zest motion-reduce:animate-none" />
          <p className="font-display text-lg font-bold">Menyalakan kamera…</p>
          <p className="text-sm text-white/70">Izinkan akses kamera jika browser menanyakannya.</p>
        </div>
      )}
      {problem && (
        <div role="alert" className="relative z-10 m-auto w-[min(92vw,26rem)] rounded-3xl border-2 border-leaf bg-white p-6 text-center text-leaf shadow-[8px_8px_0_0_var(--color-zest)]">
          <span className="mx-auto flex size-14 items-center justify-center rounded-full border-2 border-leaf bg-zest"><Icon name="camera" className="size-7" /></span>
          <h2 className="mt-4 font-display text-2xl font-extrabold">{problem.title}</h2>
          <p className="mt-2 text-sm text-leaf/75">{problem.body}</p>
          <div className="mt-5 flex flex-wrap justify-center gap-3">
            {problem.canRetry && <Btn variant="primary" onClick={cam.retry}><Icon name="refresh" className="size-4" /> Coba lagi</Btn>}
            <Btn variant="ghost" onClick={onClose}>Kembali</Btn>
          </div>
        </div>
      )}

      {/* Kontrol bawah */}
      <div className="relative z-10 mt-auto bg-gradient-to-t from-ink/90 via-ink/60 to-transparent px-4 pt-16 pb-[max(1.5rem,env(safe-area-inset-bottom))]">
        <div className="mx-auto max-w-xl">
          {controls ?? (
            <>
              {above}
              {cam.status === 'ready' && (
                <div className="mt-4 flex flex-col items-center gap-2">
                  <button
                    type="button"
                    onClick={shoot}
                    disabled={busy}
                    aria-label={shutterLabel}
                    aria-busy={busy || undefined}
                    className="group flex size-20 items-center justify-center rounded-full border-4 border-white bg-white/20 transition-transform active:scale-95 disabled:opacity-70"
                  >
                    <span className="flex size-14 items-center justify-center rounded-full border-2 border-leaf bg-zest text-leaf transition-transform group-hover:scale-105 motion-reduce:transition-none">
                      {busy ? <span aria-hidden="true" className="size-6 animate-spin rounded-full border-4 border-leaf/30 border-t-leaf motion-reduce:animate-none" /> : <Icon name="camera" className="size-7" />}
                    </span>
                  </button>
                  <span className="text-xs font-bold text-white/80">{busy ? 'Memproses…' : shutterLabel}</span>
                </div>
              )}
            </>
          )}
        </div>
      </div>
    </div>,
    document.body,
  )
}
