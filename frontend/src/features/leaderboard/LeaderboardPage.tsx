import { useState } from 'react'
import { getLeaderboard } from '../../api/resources'
import Card from '../../components/ui/Card'
import PageHeader from '../../components/ui/PageHeader'
import Pill from '../../components/ui/Pill'
import Segmented from '../../components/ui/Segmented'
import { Async, EmptyState, Skeleton } from '../../components/ui/States'
import { useResource } from '../../hooks/useResource'
import { num } from '../../lib/format'
import type { LeaderboardRow } from '../../types/domain'

const Row = ({ r, i }: { r: LeaderboardRow; i: number }) => (
  <li aria-current={r.is_me || undefined} className={`rise flex items-center gap-2.5 rounded-2xl border-2 px-3 py-3 sm:gap-4 sm:px-4 ${r.is_me ? 'border-leaf bg-zest' : 'border-leaf/20 bg-white'}`} style={{ ['--i' as string]: Math.min(i, 12) }}>
    <span className={`flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-leaf font-display text-sm font-extrabold sm:size-10 sm:text-base ${r.rank <= 3 ? 'bg-leaf text-zest' : 'bg-white'}`}>{r.rank}</span>
    <span className="min-w-0 flex-1 truncate font-semibold">{r.name}{r.is_me && ' (kamu)'}</span>
    <Pill tone="soft" className="shrink-0">Level {r.level}</Pill>
    <span className="shrink-0 text-right text-sm font-bold tabular-nums sm:w-20 sm:text-base">{num(r.xp)} XP</span>
  </li>
)

// GM-04, GM-05: 50 teratas, posisi user disorot dan selalu terlihat, filter mingguan/sepanjang waktu.
export default function LeaderboardPage() {
  const [period, setPeriod] = useState<'weekly' | 'all'>('weekly')
  const res = useResource(`leaderboard:${period}`, () => getLeaderboard(period))
  return (
    <>
      <PageHeader
        eyebrow="Peringkat"
        title="Leaderboard"
        note="Urutan berdasarkan XP. XP tidak pernah berkurang."
        actions={<Segmented label="Periode" value={period} onChange={setPeriod} options={[['weekly', 'Mingguan'], ['all', 'Sepanjang waktu']]} />}
      />
      <Async res={res} skeleton={<div className="space-y-3">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} className="h-14" />)}</div>}>
        {(lb) => (
          <div className="space-y-5">
            <Card tone="leaf">
              <p className="font-display text-sm font-bold text-zest">Posisimu</p>
              <p className="font-display text-4xl font-extrabold sm:text-5xl">
                {lb.me.rank > 0 ? `#${lb.me.rank}` : 'Belum berperingkat'}{' '}
                <span className="text-base font-bold text-white/85 sm:text-lg">· {num(lb.me.xp)} XP</span>
              </p>
            </Card>
            {lb.rows.length === 0 ? (
              <EmptyState title="Belum ada peringkat" body="Selesaikan misi atau scan sampah untuk menjadi yang pertama di papan peringkat." />
            ) : (
              <ol aria-label="Peringkat 50 teratas" className="space-y-2">{lb.rows.map((r, i) => <Row key={r.user_id} r={r} i={i} />)}</ol>
            )}
          </div>
        )}
      </Async>
    </>
  )
}
