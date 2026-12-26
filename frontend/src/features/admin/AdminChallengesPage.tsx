import { useEffect, useState } from 'react'
import { toApiError } from '../../api/errors'
import { getAdminChallenges, getAdminUsers, saveChallenge, setChallengeActive, setUserActive } from '../../api/resources'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import DataTable, { type Column } from '../../components/ui/DataTable'
import Field from '../../components/ui/Field'
import { Area, Select } from '../../components/ui/Inputs'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pagination from '../../components/ui/Pagination'
import Pill from '../../components/ui/Pill'
import Segmented from '../../components/ui/Segmented'
import { Async, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { fmtDateTime, isoToWibInput, num, timeAgo, wibInputToIso } from '../../lib/format'
import type { AdminUser, Challenge } from '../../types/domain'

type Tab = 'challenges' | 'monitor'
type Sort = 'xp' | 'points' | 'streak' | 'name'
type Status = 'all' | 'active' | 'inactive'

const blank = {
  title: '', description: '', criteria: '', category: '', type: 'daily', level_required: '1', xp_reward: '20', points_reward: '10',
  verification: 'photo', daily_quota: '1', is_active: true, starts_at: '', ends_at: '',
}
type Form = typeof blank

const toForm = (c: Challenge): Form => ({
  title: c.title, description: c.description, criteria: c.criteria, category: c.category, type: c.type, level_required: String(c.level_required),
  xp_reward: String(c.xp_reward), points_reward: String(c.points_reward), verification: c.verification, daily_quota: String(c.daily_quota),
  is_active: c.is_active, starts_at: c.starts_at ? isoToWibInput(c.starts_at) : '', ends_at: c.ends_at ? isoToWibInput(c.ends_at) : '',
})

// Tantangan dadakan (AD-05): langsung bertipe dynamic dengan jendela waktu 24 jam dari sekarang.
const flash = (): Form => ({ ...blank, type: 'dynamic', xp_reward: '60', points_reward: '40', starts_at: isoToWibInput(new Date().toISOString()), ends_at: isoToWibInput(new Date(Date.now() + 86_400_000).toISOString()) })

function ChallengeForm({ edit, init, onClose }: { edit: Challenge | null; init: Form | null; onClose: () => void }) {
  const [f, setF] = useState<Form>(blank)
  const [errs, setErrs] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [seen, setSeen] = useState<Form | null>(null)
  if (init !== seen) {
    setSeen(init)
    if (init) {
      setF(init)
      setErrs({})
    }
  }
  const set = (k: keyof Form) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const dynamic = f.type === 'dynamic'

  const submit = async () => {
    const e: Record<string, string> = {}
    const int = (v: string, min: number, max: number) => Number.isInteger(Number(v)) && v !== '' && Number(v) >= min && Number(v) <= max
    if (f.title.trim().length < 5) e.title = 'Judul minimal 5 karakter.'
    if (f.description.trim().length < 10) e.description = 'Deskripsi minimal 10 karakter.'
    if (f.criteria.trim().length < 5) e.criteria = 'Kriteria bukti wajib diisi.'
    if (!f.category.trim()) e.category = 'Kategori wajib diisi.'
    if (!int(f.xp_reward, 1, 1000)) e.xp_reward = 'XP 1 sampai 1000.'
    if (!int(f.points_reward, 0, 1000)) e.points_reward = 'Poin 0 sampai 1000.'
    if (!int(f.daily_quota, 1, 10)) e.daily_quota = 'Kuota harian 1 sampai 10.'
    if (dynamic) {
      if (!f.starts_at) e.starts_at = 'Waktu mulai wajib diisi.'
      if (!f.ends_at) e.ends_at = 'Waktu selesai wajib diisi.'
      else if (f.starts_at && f.ends_at <= f.starts_at) e.ends_at = 'Waktu selesai harus setelah waktu mulai.'
    }
    setErrs(e)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await saveChallenge({
        ...(edit ? { id: edit.id } : {}),
        title: f.title.trim(), description: f.description.trim(), criteria: f.criteria.trim(), category: f.category.trim(),
        type: f.type as Challenge['type'], level_required: Number(f.level_required), xp_reward: Number(f.xp_reward), points_reward: Number(f.points_reward),
        verification: f.verification as Challenge['verification'], daily_quota: Number(f.daily_quota), is_active: f.is_active,
        starts_at: dynamic ? wibInputToIso(f.starts_at) : null, ends_at: dynamic ? wibInputToIso(f.ends_at) : null,
      })
      toast.ok(edit ? 'Tantangan diperbarui.' : 'Tantangan ditambahkan.')
      invalidate('admin:challenges', 'missions', 'dashboard')
      onClose()
    } catch (err) {
      toast.err(toApiError(err).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={init !== null} onClose={onClose} title={edit ? 'Ubah tantangan' : dynamic ? 'Tantangan dadakan' : 'Tantangan baru'}>
      <div className="space-y-4">
        <Field label="Judul" value={f.title} onChange={set('title')} error={errs.title} maxLength={80} />
        <Area label="Deskripsi" value={f.description} onChange={set('description')} error={errs.description} maxLength={300} />
        <Area label="Kriteria bukti" value={f.criteria} onChange={set('criteria')} error={errs.criteria} maxLength={300} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Kategori" value={f.category} onChange={set('category')} error={errs.category} />
          <Select label="Tipe" value={f.type} onChange={set('type')}>
            <option value="daily">Harian</option>
            <option value="dynamic">Dadakan (berbatas waktu)</option>
          </Select>
          <Select label="Level minimal" value={f.level_required} onChange={set('level_required')}>
            {[1, 2, 3, 4, 5].map((n) => <option key={n} value={n}>Level {n}</option>)}
          </Select>
          <Select label="Verifikasi" value={f.verification} onChange={set('verification')}>
            <option value="photo">Foto bukti (AI Vision)</option>
            <option value="yolo">Deteksi sampah (AI YOLO)</option>
            <option value="none">Tanpa foto</option>
          </Select>
          <Field label="XP" type="number" inputMode="numeric" value={f.xp_reward} onChange={set('xp_reward')} error={errs.xp_reward} />
          <Field label="Poin" type="number" inputMode="numeric" value={f.points_reward} onChange={set('points_reward')} error={errs.points_reward} />
          <Field label="Kuota per hari" type="number" inputMode="numeric" value={f.daily_quota} onChange={set('daily_quota')} error={errs.daily_quota} />
        </div>
        {dynamic && (
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Mulai (WIB)" type="datetime-local" value={f.starts_at} onChange={set('starts_at')} error={errs.starts_at} />
            <Field label="Selesai (WIB)" type="datetime-local" value={f.ends_at} onChange={set('ends_at')} error={errs.ends_at} />
          </div>
        )}
        <label className="flex min-h-11 items-center gap-3 font-semibold">
          <input type="checkbox" checked={f.is_active} onChange={(e) => setF((s) => ({ ...s, is_active: e.target.checked }))} className="size-5 accent-leaf" /> Aktif dan tampil ke user
        </label>
        <Btn variant="primary" className="w-full" loading={busy} onClick={() => void submit()}>{edit ? 'Simpan perubahan' : 'Terbitkan tantangan'}</Btn>
      </div>
    </Modal>
  )
}

function Challenges() {
  const res = useResource('admin:challenges', getAdminChallenges)
  const [form, setForm] = useState<{ edit: Challenge | null; init: Form } | null>(null)
  const toggle = async (c: Challenge) => {
    try {
      await setChallengeActive(c.id, !c.is_active)
      invalidate('admin:challenges', 'missions')
    } catch (e) {
      toast.err(toApiError(e).message)
    }
  }
  const cols: Column<Challenge>[] = [
    { key: 't', header: 'Tantangan', render: (c) => <><p className="font-semibold">{c.title}</p><p className="text-xs text-leaf/80">{c.category}{c.ends_at ? ` · sampai ${fmtDateTime(c.ends_at)}` : ''}</p></> },
    { key: 'ty', header: 'Tipe', render: (c) => <Pill tone={c.type === 'dynamic' ? 'warn' : 'soft'}>{c.type === 'dynamic' ? 'Dadakan' : 'Harian'}</Pill> },
    { key: 'l', header: 'Level', render: (c) => c.level_required, align: 'right' },
    { key: 'x', header: 'XP', render: (c) => num(c.xp_reward), align: 'right' },
    { key: 'p', header: 'Poin', render: (c) => num(c.points_reward), align: 'right' },
    { key: 's', header: 'Status', render: (c) => <Pill tone={c.is_active ? 'zest' : 'white'}>{c.is_active ? 'Aktif' : 'Nonaktif'}</Pill> },
    {
      key: 'a', header: 'Aksi', align: 'right',
      render: (c) => (
        <span className="inline-flex gap-2">
          <Btn small variant="ghost" aria-label={`Ubah ${c.title}`} onClick={() => setForm({ edit: c, init: toForm(c) })}><Icon name="edit" className="size-4" /></Btn>
          <Btn small variant="ghost" onClick={() => void toggle(c)}>{c.is_active ? 'Nonaktifkan' : 'Aktifkan'}</Btn>
        </span>
      ),
    },
  ]
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap gap-3">
        <Btn variant="primary" onClick={() => setForm({ edit: null, init: blank })}><Icon name="plus" className="size-4" /> Tantangan baru</Btn>
        <Btn variant="zest" onClick={() => setForm({ edit: null, init: flash() })}><Icon name="bolt" className="size-4" /> Tantangan dadakan</Btn>
      </div>
      <Async res={res} skeleton={<Skeleton className="h-64" />}>{(list) => <DataTable caption="Daftar tantangan" columns={cols} rows={list} rowKey={(c) => c.id} />}</Async>
      <ChallengeForm edit={form?.edit ?? null} init={form?.init ?? null} onClose={() => setForm(null)} />
    </div>
  )
}

// AD-03: monitoring XP dan poin per user.
function Monitor() {
  const [search, setSearch] = useState('')
  const [q, setQ] = useState('')
  const [status, setStatus] = useState<Status>('all')
  const [sort, setSort] = useState<Sort>('xp')
  const [page, setPage] = useState(1)
  useEffect(() => {
    const t = setTimeout(() => { setQ(search); setPage(1) }, 350)
    return () => clearTimeout(t)
  }, [search])
  const res = useResource(`admin:users:${q}:${status}:${sort}:${page}`, () => getAdminUsers({ search: q, status, sort, page }))

  const toggle = async (u: AdminUser) => {
    try {
      await setUserActive(u.id, !u.is_active)
      invalidate('admin')
    } catch (e) {
      toast.err(toApiError(e).message)
    }
  }
  const cols: Column<AdminUser>[] = [
    { key: 'n', header: 'User', render: (u) => <><p className="font-semibold">{u.name}</p><p className="text-xs text-leaf/80">{u.email}</p></> },
    { key: 'l', header: 'Level', render: (u) => u.level, align: 'right' },
    { key: 'x', header: 'XP', render: (u) => num(u.xp), align: 'right' },
    { key: 'p', header: 'Poin', render: (u) => num(u.points), align: 'right' },
    { key: 's', header: 'Streak', render: (u) => `${u.streak_current} hari`, align: 'right' },
    { key: 'm', header: 'Misi', render: (u) => u.verified_total, align: 'right' },
    { key: 'c', header: 'Scan', render: (u) => u.scans_total, align: 'right' },
    { key: 'la', header: 'Aktif terakhir', render: (u) => timeAgo(u.last_active_at) },
    { key: 'a', header: 'Akun', align: 'right', render: (u) => <Btn small variant={u.is_active ? 'ghost' : 'zest'} onClick={() => void toggle(u)}>{u.is_active ? 'Nonaktifkan' : 'Aktifkan'}</Btn> },
  ]
  return (
    <div className="space-y-5">
      <Card className="grid gap-4 lg:grid-cols-[1fr_auto_auto] lg:items-end">
        <Field label="Cari nama atau email" type="search" value={search} onChange={(e) => setSearch(e.target.value)} />
        <Segmented<Status> label="Status akun" value={status} onChange={(v) => { setStatus(v); setPage(1) }} options={[['all', 'Semua'], ['active', 'Aktif'], ['inactive', 'Nonaktif']]} />
        <Segmented<Sort> label="Urutkan" value={sort} onChange={(v) => { setSort(v); setPage(1) }} options={[['xp', 'XP'], ['points', 'Poin'], ['streak', 'Streak'], ['name', 'Nama']]} />
      </Card>
      <Async res={res} skeleton={<Skeleton className="h-64" />}>
        {(p) => (
          <>
            <DataTable caption="Monitoring XP dan poin user" columns={cols} rows={p.items} rowKey={(u) => u.id} empty="Tidak ada user yang cocok" />
            <Pagination page={p.page} perPage={p.per_page} total={p.total} onPage={setPage} />
          </>
        )}
      </Async>
    </div>
  )
}

export default function AdminChallengesPage() {
  const [tab, setTab] = useState<Tab>('challenges')
  return (
    <>
      <PageHeader
        eyebrow="Panel admin"
        title="Tantangan dan XP"
        note="Kelola tantangan, terbitkan tantangan dadakan, dan pantau XP serta poin tiap user."
        actions={<Segmented<Tab> label="Bagian halaman" value={tab} onChange={setTab} options={[['challenges', 'Tantangan'], ['monitor', 'Monitoring XP dan poin']]} />}
      />
      {tab === 'challenges' ? <Challenges /> : <Monitor />}
    </>
  )
}
