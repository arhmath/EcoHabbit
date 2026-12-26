import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { createWasteLog, detectWaste, getWasteCategories } from '../../api/resources'
import { toApiError } from '../../api/errors'
import CountUp from '../../components/CountUp'
import Icon from '../../components/Icon'
import { Btn, LinkBtn } from '../../components/ui/Btn'
import Pill from '../../components/ui/Pill'
import { toast } from '../../components/ui/Toast'
import { invalidate } from '../../hooks/useResource'
import type { WasteCategory, WasteDetection, WasteLogResult } from '../../types/domain'
import CameraShell, { type CamBox } from '../camera/CameraShell'
import { useCamera } from '../camera/useCamera'
import { WASTE_NAME } from './waste'

const DETECT_EVERY_MS = 900
const MAX_DETECT_FAILS = 3
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms))

type Phase = 'live' | 'sending' | 'result'

// Halaman kamera scan: video langsung layar penuh, deteksi otomatis tiap ~1 detik, tombol rana mengirim frame resmi
// ke server untuk dihitung dan diberi XP. Tidak ada unggah dari galeri (WS-01..WS-07).
export default function ScanPage() {
  const navigate = useNavigate()
  const cam = useCamera()
  const [phase, setPhase] = useState<Phase>('live')
  const [detections, setDetections] = useState<WasteDetection[]>([])
  const [liveFailed, setLiveFailed] = useState(false)
  const [result, setResult] = useState<WasteLogResult | null>(null)
  const [error, setError] = useState('')
  const [cats, setCats] = useState<WasteCategory[]>([])
  const abort = useRef<AbortController | null>(null)

  useEffect(() => { document.title = 'Scan sampah | EcoHabbit' }, [])
  useEffect(() => { void getWasteCategories().then(setCats).catch(() => {}) }, [])
  useEffect(() => () => abort.current?.abort(), [])

  // Deteksi realtime: satu permintaan pada satu waktu, frame kecil agar ringan di data seluler.
  const { status, grab } = cam
  useEffect(() => {
    if (status !== 'ready' || phase !== 'live') {
      setDetections([])
      return
    }
    let stop = false
    let ctl: AbortController | null = null
    setLiveFailed(false)
    void (async () => {
      let fails = 0
      while (!stop) {
        const t0 = performance.now()
        if (!document.hidden) {
          const frame = await grab(512, 0.6)
          if (frame && !stop) {
            ctl = new AbortController()
            try {
              const found = await detectWaste(frame, ctl.signal)
              if (!stop) setDetections(found)
              fails = 0
            } catch {
              if (stop) return
              if (++fails >= MAX_DETECT_FAILS) {
                setDetections([])
                setLiveFailed(true)
                return
              }
            }
          }
        }
        await wait(Math.max(0, DETECT_EVERY_MS - (performance.now() - t0)))
      }
    })()
    return () => {
      stop = true
      ctl?.abort()
    }
  }, [status, phase, grab])

  const submit = async () => {
    if (phase !== 'live') return
    const photo = await cam.takePhoto()
    if (!photo) return toast.err('Kamera belum siap. Coba lagi sebentar lagi.')
    setPhase('sending')
    setError('')
    abort.current = new AbortController()
    try {
      const out = await createWasteLog(photo, abort.current.signal)
      setResult(out)
      setPhase('result')
      invalidate('dashboard', 'profile', 'history', 'leaderboard')
      if (out.total_items > 0) toast.ok(`+${out.xp_earned} XP dan +${out.points_earned} poin.`)
    } catch (e) {
      const errObj = e as { name?: string; code?: string }
      if (errObj?.name === 'AbortError' || errObj?.name === 'CanceledError' || errObj?.code === 'ERR_CANCELED') return
      setError(toApiError(e).message)
      setPhase('live')
    }
  }

  const again = () => { setResult(null); setError(''); setPhase('live') }
  const close = () => { abort.current?.abort(); if (window.history.state?.idx > 0) navigate(-1); else navigate('/challenges', { replace: true }) }

  const boxes: CamBox[] = detections.map((d, i) => ({ key: i, label: `${WASTE_NAME[d.category] ?? d.category} ${Math.round(d.confidence * 100)}%`, box: d.box }))
  const summary = useMemo(() => {
    const m = new Map<string, number>()
    detections.forEach((d) => m.set(d.category, (m.get(d.category) ?? 0) + 1))
    return [...m.entries()]
  }, [detections])
  const tip = (code: string) => cats.find((c) => c.code === code)

  const hint = liveFailed
    ? 'Deteksi langsung sedang tidak tersedia. Kamu tetap bisa menekan tombol untuk scan.'
    : detections.length === 0
      ? 'Arahkan kamera ke sampah yang sudah kamu pilah. Deteksi berjalan otomatis.'
      : `${detections.length} objek terdeteksi. Tekan tombol untuk menyimpan scan.`

  const sheet =
    phase === 'result' && result ? (
      <div className="anim-rise rounded-3xl border-2 border-leaf bg-white p-5 text-leaf shadow-[8px_8px_0_0_var(--color-zest)]">
        {result.total_items === 0 ? (
          <>
            <h2 className="font-display text-2xl font-extrabold">Tidak ada sampah terdeteksi</h2>
            <p className="mt-1 text-sm text-leaf/75">Coba lagi dengan cahaya cukup, jarak lebih dekat, dan latar polos.</p>
          </>
        ) : (
          <>
            <div className="flex items-start justify-between gap-3">
              <div>
                <p className="font-display text-sm font-bold text-leaf-600">Scan berhasil</p>
                <p className="font-display text-4xl leading-none font-extrabold">+<CountUp value={result.xp_earned} /> <span className="text-lg">XP</span></p>
                <p className="mt-1 font-display text-xl font-extrabold">+<CountUp value={result.points_earned} /> <span className="text-base">poin</span></p>
              </div>
              <div className="text-right">
                {result.daily_bonus && <Pill tone="zest">Bonus scan harian</Pill>}
                <p className="mt-2 font-display text-3xl font-extrabold">{result.total_items} <span className="text-base">item</span></p>
              </div>
            </div>
            <ul className="mt-4 max-h-36 space-y-2 overflow-y-auto pr-1">
              {result.items.map((it) => (
                <li key={it.category} className="rounded-2xl border-2 border-leaf/25 p-2.5">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-display font-bold">{WASTE_NAME[it.category] ?? it.category} <Pill tone="soft">{tip(it.category)?.kind ?? 'sampah'}</Pill></span>
                    <span className="font-display text-xl font-extrabold">{it.quantity}</span>
                  </div>
                  {tip(it.category)?.tip && <p className="mt-1 text-xs text-leaf/80">{tip(it.category)?.tip}</p>}
                </li>
              ))}
            </ul>
          </>
        )}
        <div className="mt-4 flex flex-wrap gap-3">
          <Btn variant="zest" onClick={again}><Icon name="camera" className="size-4" /> Scan lagi</Btn>
          <LinkBtn to="/challenges" variant="ghost">Ke misi</LinkBtn>
        </div>
      </div>
    ) : undefined

  return (
    <CameraShell
      cam={cam}
      title="Scan sampah"
      hint={hint}
      onClose={close}
      onShutter={() => void submit()}
      busy={phase === 'sending'}
      shutterLabel="Scan sekarang"
      boxes={phase === 'live' ? boxes : []}
      frame={phase !== 'result'}
      controls={sheet}
      above={
        <>
          {error && (
            <p role="alert" className="mx-auto mb-3 max-w-sm rounded-2xl bg-red-100 p-3 text-center text-sm font-semibold text-red-900">
              {error} <button type="button" onClick={() => void submit()} className="font-bold underline">Coba lagi</button>
            </p>
          )}
          {summary.length > 0 && (
            <ul aria-label="Ringkasan deteksi" className="flex flex-wrap justify-center gap-2">
              {summary.map(([code, n]) => (
                <li key={code}><Pill tone="zest" className="!text-sm">{WASTE_NAME[code as keyof typeof WASTE_NAME]} ×{n}</Pill></li>
              ))}
            </ul>
          )}
        </>
      }
    />
  )
}
