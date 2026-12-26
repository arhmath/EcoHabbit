import { useState } from 'react'
import { toApiError } from '../../api/errors'
import { getAdminRedemptions, getAdminRewards, saveReward } from '../../api/resources'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import DataTable, { type Column } from '../../components/ui/DataTable'
import Field from '../../components/ui/Field'
import { Area, Select } from '../../components/ui/Inputs'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pill, { StatusPill } from '../../components/ui/Pill'
import Segmented from '../../components/ui/Segmented'
import { Async, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { REWARD_TYPE_LABEL } from '../../lib/constants'
import { fmtDate, num } from '../../lib/format'
import type { Redemption, Reward } from '../../types/domain'

type Tab = 'rewards' | 'redemptions'
const blank = { title: '', description: '', terms: '', partner: '', type: 'voucher', points_price: '100', stock: '10', valid_until: '', is_active: true }
type Form = typeof blank
const toForm = (r: Reward): Form => ({ ...r, points_price: String(r.points_price), stock: String(r.stock) })

function RewardForm({ edit, init, onClose }: { edit: Reward | null; init: Form | null; onClose: () => void }) {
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

  const submit = async () => {
    const e: Record<string, string> = {}
    if (f.title.trim().length < 5) e.title = 'Judul minimal 5 karakter.'
    if (f.description.trim().length < 10) e.description = 'Deskripsi minimal 10 karakter.'
    if (f.terms.trim().length < 5) e.terms = 'Syarat dan ketentuan wajib diisi.'
    if (!f.partner.trim()) e.partner = 'Nama mitra wajib diisi.'
    if (f.points_price.trim() === '' || !Number.isInteger(Number(f.points_price)) || Number(f.points_price) < 1) e.points_price = 'Harga poin minimal 1.'
    if (f.stock.trim() === '' || !Number.isInteger(Number(f.stock)) || Number(f.stock) < 0) e.stock = 'Stok wajib berupa angka 0 atau lebih.'
    if (!f.valid_until) e.valid_until = 'Tanggal berlaku wajib diisi.'
    setErrs(e)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await saveReward({
        ...(edit ? { id: edit.id } : {}),
        title: f.title.trim(), description: f.description.trim(), terms: f.terms.trim(), partner: f.partner.trim(), type: f.type as Reward['type'],
        points_price: Number(f.points_price), stock: Number(f.stock), valid_until: f.valid_until, is_active: f.is_active,
      })
      toast.ok(edit ? 'Reward diperbarui.' : 'Reward ditambahkan.')
      invalidate('admin:rewards', 'rewards')
      onClose()
    } catch (err) {
      toast.err(toApiError(err).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={init !== null} onClose={onClose} title={edit ? 'Ubah reward' : 'Reward atau voucher baru'}>
      <div className="space-y-4">
        <Field label="Judul" value={f.title} onChange={set('title')} error={errs.title} maxLength={80} />
        <Area label="Deskripsi" value={f.description} onChange={set('description')} error={errs.description} maxLength={300} />
        <Area label="Syarat dan ketentuan" value={f.terms} onChange={set('terms')} error={errs.terms} maxLength={300} />
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Mitra" value={f.partner} onChange={set('partner')} error={errs.partner} />
          <Select label="Jenis" value={f.type} onChange={set('type')}>
            <option value="voucher">Voucher</option>
            <option value="merchandise">Merchandise</option>
            <option value="donasi">Donasi</option>
          </Select>
          <Field label="Harga (poin)" type="number" inputMode="numeric" value={f.points_price} onChange={set('points_price')} error={errs.points_price} />
          <Field label="Stok" type="number" inputMode="numeric" value={f.stock} onChange={set('stock')} error={errs.stock} />
          <Field label="Berlaku sampai" type="date" value={f.valid_until} onChange={set('valid_until')} error={errs.valid_until} />
        </div>
        <label className="flex min-h-11 items-center gap-3 font-semibold">
          <input type="checkbox" checked={f.is_active} onChange={(e) => setF((s) => ({ ...s, is_active: e.target.checked }))} className="size-5 accent-leaf" /> Tampil di katalog user
        </label>
        <Btn variant="primary" className="w-full" loading={busy} onClick={() => void submit()}>{edit ? 'Simpan perubahan' : 'Tambahkan reward'}</Btn>
      </div>
    </Modal>
  )
}

function Rewards() {
  const res = useResource('admin:rewards', getAdminRewards)
  const [form, setForm] = useState<{ edit: Reward | null; init: Form } | null>(null)
  const toggle = async (r: Reward) => {
    try {
      await saveReward({ ...r, is_active: !r.is_active })
      invalidate('admin:rewards', 'rewards')
    } catch (e) {
      toast.err(toApiError(e).message)
    }
  }
  const cols: Column<Reward>[] = [
    { key: 't', header: 'Reward', render: (r) => <><p className="font-semibold">{r.title}</p><p className="text-xs text-leaf/80">{r.partner}</p></> },
    { key: 'ty', header: 'Jenis', render: (r) => <Pill tone="soft">{REWARD_TYPE_LABEL[r.type] ?? r.type}</Pill> },
    { key: 'p', header: 'Harga', render: (r) => `${num(r.points_price)} poin`, align: 'right' },
    { key: 's', header: 'Stok', render: (r) => (r.stock === 0 ? <Pill tone="bad">Habis</Pill> : r.stock), align: 'right' },
    { key: 'v', header: 'Berlaku', render: (r) => fmtDate(r.valid_until) },
    { key: 'st', header: 'Status', render: (r) => <Pill tone={r.is_active ? 'zest' : 'white'}>{r.is_active ? 'Tampil' : 'Disembunyikan'}</Pill> },
    {
      key: 'a', header: 'Aksi', align: 'right',
      render: (r) => (
        <span className="inline-flex gap-2">
          <Btn small variant="ghost" aria-label={`Ubah ${r.title}`} onClick={() => setForm({ edit: r, init: toForm(r) })}><Icon name="edit" className="size-4" /></Btn>
          <Btn small variant="ghost" onClick={() => void toggle(r)}>{r.is_active ? 'Sembunyikan' : 'Tampilkan'}</Btn>
        </span>
      ),
    },
  ]
  return (
    <div className="space-y-5">
      <Btn variant="primary" onClick={() => setForm({ edit: null, init: blank })}><Icon name="plus" className="size-4" /> Reward atau voucher baru</Btn>
      <Async res={res} skeleton={<Skeleton className="h-64" />}>{(list) => <DataTable caption="Daftar reward" columns={cols} rows={list} rowKey={(r) => r.id} />}</Async>
      <RewardForm edit={form?.edit ?? null} init={form?.init ?? null} onClose={() => setForm(null)} />
    </div>
  )
}

function Redemptions() {
  const res = useResource('admin:redemptions', getAdminRedemptions)
  const cols: Column<Redemption>[] = [
    { key: 'u', header: 'User', render: (r) => r.user_name ?? '-' },
    { key: 'r', header: 'Reward', render: (r) => <><p className="font-semibold">{r.reward_title}</p><p className="text-xs text-leaf/80">{r.partner}</p></> },
    { key: 'c', header: 'Kode', render: (r) => <code className="font-mono text-xs font-bold">{r.code}</code> },
    { key: 'p', header: 'Poin', render: (r) => num(r.points_spent), align: 'right' },
    { key: 's', header: 'Status', render: (r) => <StatusPill status={r.status} /> },
    { key: 'd', header: 'Ditukar', render: (r) => fmtDate(r.redeemed_at) },
  ]
  return <Async res={res} skeleton={<Skeleton className="h-64" />}>{(list) => <DataTable caption="Riwayat penukaran reward" columns={cols} rows={list} rowKey={(r) => r.id} empty="Belum ada penukaran" />}</Async>
}

export default function AdminRewardsPage() {
  const [tab, setTab] = useState<Tab>('rewards')
  return (
    <>
      <PageHeader
        eyebrow="Panel admin"
        title="Reward dan voucher"
        note="Atur katalog reward, stok, dan pantau penukaran poin oleh user."
        actions={<Segmented<Tab> label="Bagian halaman" value={tab} onChange={setTab} options={[['rewards', 'Katalog'], ['redemptions', 'Penukaran']]} />}
      />
      {tab === 'rewards' ? <Rewards /> : <Redemptions />}
    </>
  )
}
