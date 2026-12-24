import { useEffect, useState, type ReactNode } from 'react'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import { toast } from '../../components/ui/Toast'
import CameraShell from './CameraShell'
import { useCamera } from './useCamera'

interface Props {
  open: boolean
  title: string
  hint?: ReactNode
  onClose: () => void
  /** Dipanggil setelah pengguna menekan "Kirim foto". Kamera ditutup sesudahnya. */
  onCapture: (photo: File) => void
}

function Inner({ title, hint, onClose, onCapture }: Omit<Props, 'open'>) {
  const cam = useCamera()
  const [shot, setShot] = useState<{ file: File; url: string } | null>(null)

  useEffect(() => () => { if (shot) URL.revokeObjectURL(shot.url) }, [shot])

  const take = async () => {
    const file = await cam.takePhoto()
    if (!file) return toast.err('Kamera belum siap. Coba lagi sebentar lagi.')
    setShot({ file, url: URL.createObjectURL(file) })
  }

  return (
    <CameraShell
      cam={cam}
      title={title}
      hint={hint}
      onClose={onClose}
      onShutter={() => void take()}
      shutterLabel="Ambil foto"
      frame={!shot}
      freezeSrc={shot?.url}
      controls={
        shot ? (
          <div className="flex flex-col gap-3">
            <p className="text-center text-sm font-semibold text-white/85">Pastikan objek terlihat jelas, lalu kirim.</p>
            <div className="flex justify-center gap-3">
              <Btn variant="ghost" onClick={() => setShot(null)}><Icon name="refresh" className="size-4" /> Foto ulang</Btn>
              <Btn variant="zest" onClick={() => onCapture(shot.file)}><Icon name="check" className="size-4" /> Kirim foto</Btn>
            </div>
          </div>
        ) : undefined
      }
    />
  )
}

/**
 * Pengambilan foto bukti misi: hanya dari kamera langsung (tanpa galeri), dengan pratinjau sebelum dikirim.
 * Kamera baru dinyalakan saat `open` dan dimatikan lagi saat ditutup.
 */
export default function CameraCapture({ open, ...rest }: Props) {
  if (!open) return null
  return <Inner {...rest} />
}
