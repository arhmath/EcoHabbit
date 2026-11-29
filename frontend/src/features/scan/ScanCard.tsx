import Icon from '../../components/Icon'
import { LinkBtn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import Pill from '../../components/ui/Pill'

/** Fitur utama: scan sampah dengan kamera langsung dan deteksi otomatis. Dipakai di dashboard dan di paling atas menu Misi. */
export default function ScanCard({ scannedToday }: { scannedToday?: boolean }) {
  return (
    <Card tone="zest" className="relative overflow-hidden">
      <div className="grid items-center gap-6 md:grid-cols-[1fr_auto]">
        <div>
          <div className="flex flex-wrap items-center gap-2">
            <Pill tone="leaf">Fitur utama</Pill>
            {scannedToday && <Pill tone="white"><Icon name="check" className="size-3.5" /> Sudah scan hari ini</Pill>}
          </div>
          <h2 className="mt-3 font-display text-3xl leading-tight font-extrabold md:text-4xl">Scan sampah hari ini</h2>
          <p className="mt-2 max-w-xl text-leaf/80">
            Arahkan kamera ke sampah yang sudah kamu pilah, jenisnya dikenali otomatis secara langsung. Scan harian memberi XP dan poin terbesar di EcoHabbit
            {scannedToday ? '.' : ', plus bonus untuk scan pertama hari ini.'}
          </p>
          <LinkBtn to="/scan" variant="primary" className="mt-5 !min-h-14 text-lg">
            <Icon name="camera" className="size-6" /> {scannedToday ? 'Scan lagi' : 'Buka kamera'}
          </LinkBtn>
        </div>
        <div aria-hidden="true" className="relative mx-auto hidden size-40 items-center justify-center rounded-3xl border-2 border-leaf bg-white md:flex">
          {['top-2 left-2 border-t-4 border-l-4 rounded-tl-2xl', 'top-2 right-2 border-t-4 border-r-4 rounded-tr-2xl', 'bottom-2 left-2 border-b-4 border-l-4 rounded-bl-2xl', 'bottom-2 right-2 border-b-4 border-r-4 rounded-br-2xl'].map((c) => (
            <span key={c} className={`absolute size-7 border-leaf ${c}`} />
          ))}
          <Icon name="recycle" className="size-16" />
        </div>
      </div>
    </Card>
  )
}
