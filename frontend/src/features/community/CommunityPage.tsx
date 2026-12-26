import { useState } from 'react'
import { toApiError } from '../../api/errors'
import { getEvents, proposeEvent } from '../../api/resources'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import Field from '../../components/ui/Field'
import { Area } from '../../components/ui/Inputs'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pill, { StatusPill } from '../../components/ui/Pill'
import ProgressBar from '../../components/ui/ProgressBar'
import Segmented from '../../components/ui/Segmented'
import { Async, EmptyState, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { fmtDateTime, isPast, num, wibInputToIso } from '../../lib/format'
import type { EventItem, EventsPayload } from '../../types/domain'

type Filter = 'all' | 'mine'
const empty = { title: '', description: '', location: '', starts_at: '', ends_at: '', quota: '20' }

function EventForm({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [f, setF] = useState(empty)
  const [errs, setErrs] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [wasOpen, setWasOpen] = useState(false)
  if (open !== wasOpen) {
    setWasOpen(open)
    if (open) setErrs({})
  }
  const set = (k: keyof typeof empty) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))

  const submit = async () => {
    const e: Record<string, string> = {}
    if (f.title.trim().length < 5) e.title = 'Judul minimal 5 karakter.'
    if (f.description.trim().length < 10) e.description = 'Deskripsi minimal 10 karakter.'
    if (!f.location.trim()) e.location = 'Lokasi wajib diisi.'
    if (!f.starts_at) e.starts_at = 'Waktu mulai wajib diisi.'
    else if (isPast(wibInputToIso(f.starts_at))) e.starts_at = 'Waktu mulai harus di masa depan.'
    if (!f.ends_at) e.ends_at = 'Waktu selesai wajib diisi.'
    else if (f.starts_at && f.ends_at <= f.starts_at) e.ends_at = 'Waktu selesai harus setelah waktu mulai.'
    const quota = f.quota.trim() === '' ? NaN : Number(f.quota)
    if (!Number.isInteger(quota) || quota < 1 || quota > 1000) e.quota = 'Kuota 1 sampai 1000 orang.'
    setErrs(e)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await proposeEvent({ title: f.title.trim(), description: f.description.trim(), location: f.location.trim(), starts_at: wibInputToIso(f.starts_at), ends_at: wibInputToIso(f.ends_at), quota }, null)
      toast.ok('Event terkirim. Admin akan meninjaunya.')
      invalidate('events', 'admin')
      setF(empty)
      setErrs({})
      onClose()
    } catch (err) {
      const apiErr = toApiError(err)
      const serverFieldErrs: Record<string, string> = {}
      Object.entries(apiErr.fieldErrors).forEach(([k, msgs]) => {
        if (msgs?.[0]) serverFieldErrs[k] = msgs[0]
      })
      if (Object.keys(serverFieldErrs).length) setErrs(serverFieldErrs)
      toast.err(apiErr.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} onClose={onClose} title="Ajukan event">
      <div className="space-y-4">
        <Field label="Judul event" value={f.title} onChange={set('title')} error={errs.title} maxLength={80} />
        <Area label="Deskripsi" value={f.description} onChange={set('description')} error={errs.description} maxLength={500} />
        <Field label="Lokasi" value={f.location} onChange={set('location')} error={errs.location} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Mulai (WIB)" type="datetime-local" value={f.starts_at} onChange={set('starts_at')} error={errs.starts_at} />
          <Field label="Selesai (WIB)" type="datetime-local" value={f.ends_at} onChange={set('ends_at')} error={errs.ends_at} />
        </div>
        <Field label="Kuota peserta" type="number" inputMode="numeric" min={1} value={f.quota} onChange={set('quota')} error={errs.quota} />
        <Btn variant="primary" className="w-full" loading={busy} onClick={() => void submit()}>Kirim pengajuan</Btn>
      </div>
    </Modal>
  )
}

function Eligibility({ d, onOpen }: { d: EventsPayload; onOpen: () => void }) {
  const ok = d.user_level >= d.min_level
  return (
    <Card tone={ok ? 'zest' : 'leaf'} className="flex flex-wrap items-center justify-between gap-4">
      <div className="min-w-0 flex-1">
        <p className="font-display text-xl font-extrabold">{ok ? 'Kamu bisa mengajukan event' : `Pengajuan event terbuka di level ${d.min_level}`}</p>
        {ok ? (
          <p className="text-sm">Ajak komunitas beraksi. Admin meninjau pengajuanmu sebelum tampil untuk semua orang.</p>
        ) : (
          <div className="mt-3 max-w-md">
            <ProgressBar tone="zest" label="Progres XP menuju level pengajuan event" value={d.user_xp} max={d.min_level_xp} />
            <p className="mt-1 text-sm text-white/85">{num(d.user_xp)} dari {num(d.min_level_xp)} XP · kurang {num(d.min_level_xp - d.user_xp)} XP</p>
          </div>
        )}
      </div>
      <Btn variant={ok ? 'primary' : 'onleaf'} disabled={!ok} onClick={onOpen}>
        {ok ? <><Icon name="plus" className="size-4" /> Ajukan event</> : <><Icon name="lock" className="size-4" /> Terkunci</>}
      </Btn>
    </Card>
  )
}

function Event({ e, i }: { e: EventItem; i: number }) {
  const over = isPast(e.ends_at)
  return (
    <li>
      <Card lift tone={e.is_mine && e.status !== 'approved' ? 'soft' : 'white'} style={{ ['--i' as string]: Math.min(i, 8) }} className={`h-full ${over ? 'opacity-70' : ''}`}>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <h2 className="font-display text-xl font-extrabold">{e.title}</h2>
          {e.is_mine ? <StatusPill status={e.status} /> : over ? <Pill tone="white">Selesai</Pill> : <Pill tone="zest">Akan datang</Pill>}
        </div>
        <p className="mt-2 text-sm">{e.description}</p>
        <ul className="mt-3 space-y-1 text-sm font-semibold">
          <li className="flex items-center gap-2"><Icon name="calendar" className="size-4 shrink-0" /> {fmtDateTime(e.starts_at)}</li>
          <li className="flex items-center gap-2"><Icon name="pin" className="size-4 shrink-0" /> {e.location}</li>
          <li className="flex items-center gap-2"><Icon name="users" className="size-4 shrink-0" /> Kuota {e.quota} orang · oleh {e.is_mine ? 'kamu' : e.proposer_name}</li>
        </ul>
        {e.review_note && <p role="alert" className="mt-3 rounded-xl bg-red-100 p-2 text-sm text-red-900">Catatan admin: {e.review_note}</p>}
      </Card>
    </li>
  )
}

export default function CommunityPage() {
  const res = useResource('events', getEvents)
  const [filter, setFilter] = useState<Filter>('all')
  const [form, setForm] = useState(false)

  return (
    <>
      <PageHeader
        eyebrow="Komunitas"
        title="Event komunitas"
        note="Ikuti aksi lingkungan di sekitarmu atau ajukan event sendiri setelah mencapai level tertentu."
        actions={<Segmented<Filter> label="Filter event" value={filter} onChange={setFilter} options={[['all', 'Semua'], ['mine', 'Pengajuanku']]} />}
      />
      <Async res={res} skeleton={<div className="space-y-5"><Skeleton className="h-32" /><div className="grid gap-5 md:grid-cols-2">{[0, 1].map((i) => <Skeleton key={i} className="h-48" />)}</div></div>}>
        {(d) => {
          const list = d.events.filter((e) => filter === 'all' || e.is_mine)
          return (
            <div className="space-y-5">
              <Eligibility d={d} onOpen={() => setForm(true)} />
              {list.length === 0 ? <EmptyState title={filter === 'mine' ? 'Belum ada pengajuan' : 'Belum ada event'} body="Event baru akan muncul di sini setelah disetujui admin." /> : (
                <ul className="grid gap-5 md:grid-cols-2">{list.map((e, i) => <Event key={e.id} e={e} i={i} />)}</ul>
              )}
            </div>
          )
        }}
      </Async>
      <EventForm open={form} onClose={() => setForm(false)} />
    </>
  )
}
