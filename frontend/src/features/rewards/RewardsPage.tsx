import { useState } from 'react'
import { toApiError } from '../../api/errors'
import { getPointTransactions, getProfile, getRedemptions, getRewards, redeemReward } from '../../api/resources'
import CountUp from '../../components/CountUp'
import Icon from '../../components/Icon'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pill, { StatusPill } from '../../components/ui/Pill'
import ProgressBar from '../../components/ui/ProgressBar'
import Segmented from '../../components/ui/Segmented'
import { Async, EmptyState, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { fmtDate, num, timeAgo } from '../../lib/format'
import type { Redemption, Reward, RewardType } from '../../types/domain'

export const TYPE_LABEL: Record<RewardType, string> = { voucher: 'Voucher', merchandise: 'Merchandise', donasi: 'Donasi' }
type Tab = 'catalog' | 'mine' | 'history'
type Filter = 'all' | RewardType

const copy = async (text: string) => {
  try {
    await navigator.clipboard.writeText(text)
    toast.ok('Kode disalin.')
  } catch {
    toast.info(`Salin manual: ${text}`)
  }
}

function RewardCard({ r, balance, i, onPick }: { r: Reward; balance: number; i: number; onPick: (r: Reward) => void }) {
  const out = r.stock <= 0
  const short = Math.max(0, r.points_price - balance)
  return (
    <li>
      <Card lift tone={out ? 'white' : 'soft'} style={{ ['--i' as string]: Math.min(i, 8) }} className={`flex h-full flex-col ${out ? 'opacity-70' : ''}`}>
        <div className="flex items-start justify-between gap-2">
          <Pill tone="white">{TYPE_LABEL[r.type]}</Pill>
          <span className="text-xs font-bold">{out ? 'Stok habis' : `Stok ${r.stock}`}</span>
        </div>
        <h2 className="mt-3 font-display text-xl font-extrabold">{r.title}</h2>
        <p className="text-sm font-semibold text-leaf/70">{r.partner}</p>
        <p className="mt-2 flex-1 text-sm">{r.description}</p>
        <p className="mt-2 text-xs text-leaf/70">Berlaku sampai {fmtDate(r.valid_until)}</p>
        {!out && short > 0 && (
          <div className="mt-3">
            <ProgressBar label={`Poin terkumpul untuk ${r.title}`} value={balance} max={r.points_price} />
            <p className="mt-1 text-xs font-semibold">Kurang {num(short)} poin</p>
          </div>
        )}
        <div className="mt-4 flex items-center justify-between gap-3">
          <p className="flex items-center gap-1.5 font-display text-2xl font-extrabold"><Icon name="coin" className="size-6" /> {num(r.points_price)}</p>
          <Btn small variant="primary" disabled={out || short > 0} onClick={() => onPick(r)}>{out ? 'Habis' : short > 0 ? 'Poin kurang' : 'Tukar'}</Btn>
        </div>
      </Card>
    </li>
  )
}

function Voucher({ v, i }: { v: Redemption; i: number }) {
  return (
    <li>
      <Card lift tone={v.status === 'active' ? 'zest' : 'white'} style={{ ['--i' as string]: Math.min(i, 8) }}>
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h2 className="truncate font-display text-xl font-extrabold">{v.reward_title}</h2>
            <p className="text-sm text-leaf/75">{v.partner} · ditukar {timeAgo(v.redeemed_at)}</p>
          </div>
          <StatusPill status={v.status} />
        </div>
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-dashed border-leaf p-3">
          <code className="break-all font-mono text-base font-bold tracking-wider sm:text-lg">{v.code}</code>
          <Btn small variant="ghost" onClick={() => void copy(v.code)}><Icon name="copy" className="size-4" /> Salin</Btn>
        </div>
        <p className="mt-2 text-xs text-leaf/70">Berlaku sampai {fmtDate(v.valid_until)} · {num(v.points_spent)} poin</p>
      </Card>
    </li>
  )
}

export default function RewardsPage() {
  const [tab, setTab] = useState<Tab>('catalog')
  const [filter, setFilter] = useState<Filter>('all')
  const [pick, setPick] = useState<Reward | null>(null)
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<Redemption | null>(null)

  const profile = useResource('profile:rewards', getProfile)
  const rewards = useResource('rewards', getRewards)
  const mine = useResource('redemptions', getRedemptions)
  const tx = useResource('points:tx', getPointTransactions)
  const balance = profile.data?.points ?? 0

  const redeem = async () => {
    if (!pick) return
    setBusy(true)
    try {
      const r = await redeemReward(pick.id)
      setPick(null)
      setDone(r)
      invalidate('rewards', 'redemptions', 'points', 'profile', 'dashboard')
    } catch (e) {
      toast.err(toApiError(e).message)
      setPick(null)
      invalidate('rewards', 'profile')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <PageHeader
        eyebrow="Reward"
        title="Tukar poinmu"
        note="Poin didapat dari misi dan scan sampah. Tukarkan dengan voucher, merchandise, atau donasi."
        actions={<Segmented<Tab> label="Bagian reward" value={tab} onChange={setTab} options={[['catalog', 'Katalog'], ['mine', 'Voucher saya'], ['history', 'Riwayat poin']]} />}
      />
      <div className="space-y-5">
        <Card tone="leaf" className="flex items-center justify-between gap-4">
          <div>
            <p className="font-display text-sm font-bold text-zest">Saldo poin</p>
            <p className="font-display text-5xl font-extrabold"><CountUp value={balance} /></p>
          </div>
          <span className="flex size-16 shrink-0 items-center justify-center rounded-full border-2 border-zest text-zest"><Icon name="coin" className="size-9" /></span>
        </Card>

        {tab === 'catalog' && (
          <>
            <Segmented<Filter> label="Jenis reward" value={filter} onChange={setFilter} options={[['all', 'Semua'], ['voucher', 'Voucher'], ['merchandise', 'Merchandise'], ['donasi', 'Donasi']]} />
            <Async res={rewards} skeleton={<div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-64" />)}</div>}>
              {(list) => {
                const shown = list.filter((r) => filter === 'all' || r.type === filter)
                return shown.length === 0 ? <EmptyState title="Belum ada reward" body="Reward baru segera hadir." /> : (
                  <ul className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">{shown.map((r, i) => <RewardCard key={r.id} r={r} i={i} balance={balance} onPick={setPick} />)}</ul>
                )
              }}
            </Async>
          </>
        )}

        {tab === 'mine' && (
          <Async res={mine} skeleton={<div className="grid gap-5 md:grid-cols-2">{[0, 1].map((i) => <Skeleton key={i} className="h-44" />)}</div>}>
            {(list) => list.length === 0 ? <EmptyState title="Belum ada voucher" body="Tukar poinmu di katalog untuk mendapat kode." action={<Btn small variant="zest" onClick={() => setTab('catalog')}>Lihat katalog</Btn>} /> : (
              <ul className="grid gap-5 md:grid-cols-2">{list.map((v, i) => <Voucher key={v.id} v={v} i={i} />)}</ul>
            )}
          </Async>
        )}

        {tab === 'history' && (
          <Card>
            <h2 className="mb-4 font-display text-2xl font-extrabold">Riwayat poin</h2>
            <Async res={tx} skeleton={<div className="space-y-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-12" />)}</div>}>
              {(list) => list.length === 0 ? <EmptyState title="Belum ada transaksi" /> : (
                <ul className="divide-y-2 divide-leaf/10">
                  {list.map((t) => (
                    <li key={t.id} className="flex items-center justify-between gap-3 py-3">
                      <div className="min-w-0"><p className="truncate font-semibold">{t.label}</p><p className="text-sm text-leaf/70">{timeAgo(t.at)}</p></div>
                      <b className={`shrink-0 tabular-nums ${t.amount < 0 ? 'text-red-800' : ''}`}>{t.amount > 0 ? '+' : ''}{num(t.amount)}</b>
                    </li>
                  ))}
                </ul>
              )}
            </Async>
          </Card>
        )}
      </div>

      <Modal open={pick !== null} onClose={() => setPick(null)} title="Tukar reward ini?">
        {pick && (
          <div className="space-y-4">
            <div>
              <p className="font-display text-xl font-bold">{pick.title}</p>
              <p className="text-sm text-leaf/75">{pick.partner}</p>
            </div>
            <p className="rounded-2xl bg-zest-soft p-3 text-sm">{pick.terms}</p>
            <p className="text-sm">Saldo <b>{num(balance)}</b> poin dikurangi <b>{num(pick.points_price)}</b> poin, sisa <b>{num(balance - pick.points_price)}</b> poin.</p>
            <div className="flex gap-3">
              <Btn variant="ghost" className="flex-1" onClick={() => setPick(null)}>Batal</Btn>
              <Btn variant="primary" className="flex-1" loading={busy} onClick={() => void redeem()}>Tukar sekarang</Btn>
            </div>
          </div>
        )}
      </Modal>

      <Modal open={done !== null} onClose={() => setDone(null)} title="Penukaran berhasil!">
        {done && (
          <div className="space-y-4">
            <p>Kode untuk <b>{done.reward_title}</b>:</p>
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-dashed border-leaf bg-zest p-4">
              <code className="font-mono text-xl font-bold tracking-wider">{done.code}</code>
              <Btn small variant="ghost" onClick={() => void copy(done.code)}><Icon name="copy" className="size-4" /> Salin</Btn>
            </div>
            <p className="text-sm text-leaf/75">Berlaku sampai {fmtDate(done.valid_until)}. Kode juga tersimpan di tab Voucher saya.</p>
            <Btn variant="zest" className="w-full" onClick={() => { setDone(null); setTab('mine') }}>Lihat voucher saya</Btn>
          </div>
        )}
      </Modal>
    </>
  )
}
