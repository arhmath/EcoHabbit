import { useState } from 'react'
import { toApiError } from '../../api/errors'
import { cancelEvent, getAdminEvents, reviewEvent } from '../../api/resources'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import { Area } from '../../components/ui/Inputs'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import { StatusPill } from '../../components/ui/Pill'
import Segmented from '../../components/ui/Segmented'
import { Async, EmptyState, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { fmtDateTime } from '../../lib/format'
import type { EventItem, EventStatus } from '../../types/domain'

type Filter = 'all' | EventStatus

// AD-06: monitoring event, setujui atau tolak (alasan wajib), dan batalkan event yang sudah disetujui.
export default function AdminCommunityPage() {
  const res = useResource('admin:events', getAdminEvents)
  const [filter, setFilter] = useState<Filter>('pending')
  const [rejecting, setRejecting] = useState<EventItem | null>(null)
  const [cancelling, setCancelling] = useState<EventItem | null>(null)
  const [note, setNote] = useState('')
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState<number | null>(null)

  const done = () => invalidate('admin', 'events')
  const run = async (id: number, fn: () => Promise<void>, ok: string) => {
    setBusy(id)
    try {
      await fn()
      toast.ok(ok)
      done()
      return true
    } catch (e) {
      const a = toApiError(e)
      setErr(a.fieldErrors.note?.[0] ?? a.message)
      toast.err(a.message)
      return false
    } finally {
      setBusy(null)
    }
  }
  const reject = async () => {
    if (!rejecting) return
    if (!note.trim()) return setErr('Alasan penolakan wajib diisi.')
    if (await run(rejecting.id, () => reviewEvent(rejecting.id, 'rejected', note), 'Event ditolak.')) setRejecting(null)
  }

  return (
    <>
      <PageHeader
        eyebrow="Panel admin"
        title="Monitoring komunitas"
        note="Tinjau event yang diajukan user dan pantau event yang sedang berjalan."
        actions={<Segmented<Filter> label="Status event" value={filter} onChange={setFilter} options={[['pending', 'Menunggu'], ['approved', 'Disetujui'], ['rejected', 'Ditolak'], ['cancelled', 'Dibatalkan'], ['all', 'Semua']]} />}
      />
      <Async res={res} skeleton={<div className="grid gap-5 md:grid-cols-2">{[0, 1].map((i) => <Skeleton key={i} className="h-52" />)}</div>}>
        {(all) => {
          const list = all.filter((e) => filter === 'all' || e.status === filter)
          return list.length === 0 ? <EmptyState title="Tidak ada event" body="Tidak ada event dengan status ini." /> : (
            <ul className="grid gap-5 md:grid-cols-2">
              {list.map((e, i) => (
                <li key={e.id}>
                  <Card lift style={{ ['--i' as string]: Math.min(i, 8) }} className="flex h-full flex-col">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                      <h2 className="font-display text-xl font-extrabold">{e.title}</h2>
                      <StatusPill status={e.status} />
                    </div>
                    <p className="mt-1 text-sm font-semibold text-leaf/75">Diajukan {e.proposer_name}</p>
                    <p className="mt-2 flex-1 text-sm">{e.description}</p>
                    <ul className="mt-3 space-y-1 text-sm font-semibold">
                      <li className="flex items-center gap-2"><Icon name="calendar" className="size-4 shrink-0" /> {fmtDateTime(e.starts_at)}</li>
                      <li className="flex items-center gap-2"><Icon name="pin" className="size-4 shrink-0" /> {e.location}</li>
                      <li className="flex items-center gap-2"><Icon name="users" className="size-4 shrink-0" /> Kuota {e.quota} orang</li>
                    </ul>
                    {e.review_note && <p className="mt-3 rounded-xl bg-red-100 p-2 text-sm text-red-900">Alasan: {e.review_note}</p>}
                    {e.status === 'pending' && (
                      <div className="mt-4 flex flex-wrap gap-3">
                        <Btn small variant="primary" className="flex-1" loading={busy === e.id} onClick={() => void run(e.id, () => reviewEvent(e.id, 'approved', ''), 'Event disetujui.')}>Setujui</Btn>
                        <Btn small variant="ghost" className="flex-1" onClick={() => { setNote(''); setErr(''); setRejecting(e) }}>Tolak</Btn>
                      </div>
                    )}
                    {e.status === 'approved' && (
                      <Btn small variant="danger" className="mt-4 self-start" loading={busy === e.id} onClick={() => setCancelling(e)}>Batalkan event</Btn>
                    )}
                  </Card>
                </li>
              ))}
            </ul>
          )
        }}
      </Async>
      <Modal open={rejecting !== null} onClose={() => setRejecting(null)} title="Tolak event">
        <div className="space-y-4">
          <p className="text-sm">Event <b>{rejecting?.title}</b> akan ditolak. Alasan ini dilihat oleh pengaju.</p>
          <Area label="Alasan penolakan" value={note} onChange={(e) => { setNote(e.target.value); setErr('') }} error={err} maxLength={300} />
          <Btn variant="danger" className="w-full" loading={busy !== null} onClick={() => void reject()}>Tolak event</Btn>
        </div>
      </Modal>
      <Modal open={cancelling !== null} onClose={() => setCancelling(null)} title="Batalkan event ini?">
        <div className="space-y-4">
          <p className="text-sm">Event <b>{cancelling?.title}</b> yang sudah disetujui akan diubah menjadi dibatalkan.</p>
          <div className="flex gap-3">
            <Btn variant="ghost" className="flex-1" onClick={() => setCancelling(null)}>Kembali</Btn>
            <Btn
              variant="danger"
              className="flex-1"
              loading={busy !== null}
              onClick={() => {
                if (!cancelling) return
                void run(cancelling.id, () => cancelEvent(cancelling.id), 'Event dibatalkan.').then((ok) => ok && setCancelling(null))
              }}
            >
              Ya, batalkan
            </Btn>
          </div>
        </div>
      </Modal>
    </>
  )
}
