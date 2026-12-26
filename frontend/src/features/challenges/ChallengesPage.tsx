import { useEffect, useRef, useState } from 'react'
import { getDashboardSummary, getMissions, getSubmission, submitMission } from '../../api/resources'
import { toApiError } from '../../api/errors'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pill, { StatusPill } from '../../components/ui/Pill'
import { Async, EmptyState, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import type { Mission, Submission } from '../../types/domain'
import CameraCapture from '../camera/CameraCapture'
import ScanCard from '../scan/ScanCard'

const wait = (ms: number) => new Promise((r) => setTimeout(r, ms))

export default function ChallengesPage() {
  const res = useResource('missions', getMissions)
  const summary = useResource('dashboard:summary', getDashboardSummary)
  const [busy, setBusy] = useState<number | null>(null)
  const [levelUp, setLevelUp] = useState<string | null>(null)
  const [cameraFor, setCameraFor] = useState<Mission | null>(null)
  const mountedRef = useRef(true)

  useEffect(() => {
    mountedRef.current = true
    return () => {
      mountedRef.current = false
    }
  }, [])

  const refresh = () => invalidate('missions', 'dashboard', 'profile', 'history', 'leaderboard')

  const finish = (m: Mission, s: Submission) => {
    if (!mountedRef.current) return
    if (s.status === 'verified' && s.result) {
      toast.ok(`+${s.result.xp_earned} XP dan +${s.result.points_earned} poin dari "${m.title}".`)
      if (s.result.leveled_up) setLevelUp(s.result.new_level_name)
    } else if (s.status === 'rejected') toast.err(s.rejection_reason ?? 'Bukti ditolak. Kamu bisa kirim ulang.')
  }

  const send = async (m: Mission, file: File | null) => {
    setBusy(m.id)
    try {
      let s = await submitMission(m.id, file)
      for (let i = 0; mountedRef.current && s.status === 'pending' && i < 20; i++) {
        await wait(1200)
        if (!mountedRef.current) return
        s = await getSubmission(s.id)
      }
      if (!mountedRef.current) return
      finish(m, s)
      if (s.status === 'pending') toast.info('Verifikasi masih berjalan. Cek lagi sebentar.')
    } catch (e) {
      if (mountedRef.current) toast.err(toApiError(e).message)
    } finally {
      if (mountedRef.current) setBusy(null)
      refresh()
    }
  }

  const act = (m: Mission) => {
    if (m.verification === 'none') return void send(m, null)
    setCameraFor(m)
  }

  return (
    <>
      <PageHeader eyebrow="Misi" title="Misi & scan" note="Scan sampah dengan kamera dan kerjakan misi harian di satu tempat. Semua foto diambil langsung dari kamera." />
      <div className="mb-8">
        <ScanCard scannedToday={summary.data?.scan_today} />
      </div>
      <h2 className="rise mb-4 font-display text-2xl font-extrabold">Misi harian</h2>
      <Async res={res} skeleton={<div className="grid gap-5 md:grid-cols-2">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-44" />)}</div>}>
        {(list) =>
          list.length === 0 ? (
            <EmptyState title="Belum ada misi aktif" body="Misi baru belum tersedia saat ini. Kamu tetap bisa mengumpulkan XP dan poin lewat Scan sampah di atas." />
          ) : (
            <ul className="grid gap-5 md:grid-cols-2">
              {list.map((m, i) => {
                const done = m.today_status === 'verified' || m.today_status === 'pending'
                const disabled = m.locked || m.quota_left <= 0 || done
                const needsCamera = m.verification !== 'none'
                return (
                  <li key={m.id}>
                    <Card tone={m.locked ? 'white' : done ? 'soft' : 'white'} lift={!m.locked} style={{ ['--i' as string]: i }} className={m.locked ? 'opacity-80' : ''}>
                      <div className="flex items-start justify-between gap-3">
                        <div>
                          <Pill tone="soft">{m.category}</Pill>
                          <h2 className="mt-2 font-display text-xl font-extrabold">{m.title}</h2>
                        </div>
                        {m.locked ? <Icon name="lock" className="size-6" /> : <StatusPill status={m.today_status} />}
                      </div>
                      <p className="mt-2 text-sm text-leaf/80">{m.locked ? `Terbuka di level ${m.level_required} (${m.unlock_xp} XP).` : m.description}</p>
                      {m.rejection_reason && <p role="alert" className="mt-2 rounded-xl bg-red-100 p-2 text-sm text-red-900">{m.rejection_reason}</p>}
                      <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm font-bold">+{m.xp_reward} XP · +{m.points_reward} poin</p>
                        <Btn small variant="zest" disabled={disabled} loading={busy === m.id} onClick={() => act(m)}>
                          <Icon name={needsCamera ? 'camera' : 'check'} className="size-4" />
                          {m.quota_left <= 0 && !m.locked ? 'Kuota habis' : needsCamera ? (m.today_status === 'rejected' ? 'Foto ulang' : 'Buka kamera') : 'Selesai'}
                        </Btn>
                      </div>
                    </Card>
                  </li>
                )
              })}
            </ul>
          )
        }
      </Async>
      <CameraCapture
        open={cameraFor !== null}
        title={cameraFor?.title ?? 'Foto misi'}
        hint={cameraFor?.criteria}
        onClose={() => setCameraFor(null)}
        onCapture={(photo) => {
          const m = cameraFor
          setCameraFor(null)
          if (m) void send(m, photo)
        }}
      />
      <Modal open={levelUp !== null} onClose={() => setLevelUp(null)} title="Naik level!">
        <p className="text-lg">Tanamanmu tumbuh menjadi <b>{levelUp}</b>.</p>
        <Btn className="mt-5" variant="zest" onClick={() => setLevelUp(null)}>Lanjut</Btn>
      </Modal>
    </>
  )
}
