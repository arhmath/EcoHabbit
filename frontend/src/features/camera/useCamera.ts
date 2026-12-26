import { useCallback, useEffect, useRef, useState } from 'react'

export type CamStatus = 'starting' | 'ready' | 'denied' | 'nodevice' | 'insecure' | 'error'
export type Facing = 'environment' | 'user'

/**
 * Kamera langsung lewat getUserMedia. Sengaja tanpa <input type="file">: pengguna tidak bisa memilih foto dari galeri,
 * hanya frame yang benar-benar diambil dari kamera saat itu. Stream dimatikan saat komponen dilepas atau tab disembunyikan.
 */
export function useCamera(active = true) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const [facing, setFacing] = useState<Facing>('environment')
  const [status, setStatus] = useState<CamStatus>('starting')
  const [attempt, setAttempt] = useState(0)
  const [canFlip, setCanFlip] = useState(false)
  const [dims, setDims] = useState<{ w: number; h: number } | null>(null)

  useEffect(() => {
    if (!active) return
    let cancelled = false
    setStatus('starting')
    setDims(null)

    if (!navigator.mediaDevices?.getUserMedia) {
      setStatus(window.isSecureContext ? 'error' : 'insecure')
      return
    }

    navigator.mediaDevices
      .getUserMedia({ video: { facingMode: { ideal: facing }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false })
      .then(async (stream) => {
        if (cancelled) return stream.getTracks().forEach((t) => t.stop())
        streamRef.current = stream
        const v = videoRef.current
        if (v) {
          v.srcObject = stream
          await v.play().catch(() => {})
          if (v.videoWidth) setDims({ w: v.videoWidth, h: v.videoHeight })
        }
        setStatus('ready')
        void navigator.mediaDevices.enumerateDevices().then((d) => !cancelled && setCanFlip(d.filter((x) => x.kind === 'videoinput').length > 1)).catch(() => {})
      })
      .catch((e: DOMException) => {
        if (cancelled) return
        if (e.name === 'NotAllowedError' || e.name === 'SecurityError') setStatus('denied')
        else if (e.name === 'NotFoundError' || e.name === 'OverconstrainedError') setStatus('nodevice')
        else setStatus('error')
      })

    return () => {
      cancelled = true
      streamRef.current?.getTracks().forEach((t) => t.stop())
      streamRef.current = null
      if (videoRef.current) videoRef.current.srcObject = null
    }
  }, [active, facing, attempt])

  // Peramban seluler sering mematikan kamera saat tab di latar belakang: nyalakan ulang saat kembali.
  useEffect(() => {
    if (!active) return
    const onVisible = () => {
      if (document.visibilityState !== 'visible') return
      const live = streamRef.current?.getVideoTracks().some((t) => t.readyState === 'live')
      if (streamRef.current && !live) setAttempt((n) => n + 1)
    }
    document.addEventListener('visibilitychange', onVisible)
    return () => document.removeEventListener('visibilitychange', onVisible)
  }, [active])

  const onMetadata = useCallback(() => {
    const v = videoRef.current
    if (v?.videoWidth) setDims({ w: v.videoWidth, h: v.videoHeight })
  }, [])

  /** Ambil satu frame saat ini sebagai JPEG. Sisi terpanjang dibatasi `maxSide` (kecil untuk deteksi, besar untuk hasil akhir). */
  const grab = useCallback(
    (maxSide: number, quality: number) =>
      new Promise<Blob | null>((resolve) => {
        const v = videoRef.current
        if (!v || !v.videoWidth || v.readyState < 2) return resolve(null)
        const scale = Math.min(1, maxSide / Math.max(v.videoWidth, v.videoHeight))
        const c = document.createElement('canvas')
        c.width = Math.round(v.videoWidth * scale)
        c.height = Math.round(v.videoHeight * scale)
        const ctx = c.getContext('2d')
        if (!ctx) return resolve(null)
        ctx.drawImage(v, 0, 0, c.width, c.height)
        c.toBlob(resolve, 'image/jpeg', quality)
      }),
    [],
  )

  /** Foto resmi dari kamera: maks 1280 px, JPEG. Mengembalikan null bila kamera belum siap. */
  const takePhoto = useCallback(async (): Promise<File | null> => {
    const blob = await grab(1280, 0.85)
    return blob ? new File([blob], `kamera-${Date.now()}.jpg`, { type: 'image/jpeg' }) : null
  }, [grab])

  return {
    videoRef,
    status,
    facing,
    canFlip,
    dims,
    onMetadata,
    grab,
    takePhoto,
    retry: () => setAttempt((n) => n + 1),
    flip: () => setFacing((f) => (f === 'environment' ? 'user' : 'environment')),
  }
}

export type Camera = ReturnType<typeof useCamera>
