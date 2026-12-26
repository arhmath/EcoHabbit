import { useState } from 'react'
import { toApiError } from '../../api/errors'
import { getLevelModules, getLevels, getMissions, getProfile, saveReflection } from '../../api/resources'
import CountUp from '../../components/CountUp'
import Icon from '../../components/Icon'
import PlantLevel from '../../components/PlantLevel'
import { Btn } from '../../components/ui/Btn'
import Card from '../../components/ui/Card'
import { Area } from '../../components/ui/Inputs'
import Modal from '../../components/ui/Modal'
import PageHeader from '../../components/ui/PageHeader'
import Pill from '../../components/ui/Pill'
import ProgressBar from '../../components/ui/ProgressBar'
import { Async, Skeleton } from '../../components/ui/States'
import { toast } from '../../components/ui/Toast'
import { invalidate, useResource } from '../../hooks/useResource'
import { num } from '../../lib/format'
import type { Level, LevelModule, Mission, Profile } from '../../types/domain'

// Tiap naik level, tantangan makin sulit (catatan SRS). Label ini hanya tampilan; XP dan syarat naik level dari server.
const DIFFICULTY = ['Pemula', 'Mudah', 'Menengah', 'Sulit', 'Ahli']

interface Overview { profile: Profile; levels: Level[]; missions: Mission[]; modules: LevelModule[] }

// Key diawali "profile" supaya ikut disegarkan saat XP berubah (invalidate('profile') di halaman Misi dan Scan).
const load = async (): Promise<Overview> => {
  const [profile, levels, missions, modules] = await Promise.all([getProfile(), getLevels(), getMissions(), getLevelModules()])
  return { profile, levels, missions, modules }
}

function Reflection({ mod, onClose, onSaved }: { mod: LevelModule | null; onClose: () => void; onSaved: () => void }) {
  const [answers, setAnswers] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  // Reset saat modul berganti.
  const [seen, setSeen] = useState<number | null>(null)
  if (mod && seen !== mod.level) {
    setSeen(mod.level)
    setAnswers(mod.answers ?? mod.questions.map(() => ''))
    setError('')
  }
  if (!mod && seen !== null) setSeen(null)

  const submit = async () => {
    if (!mod) return
    if (answers.some((a) => a.trim().length < 5)) return setError('Isi semua pertanyaan, minimal 5 karakter.')
    setBusy(true)
    setError('')
    try {
      await saveReflection(mod.level, answers)
      toast.ok(`Refleksi level ${mod.level} tersimpan.`)
      onSaved()
      onClose()
    } catch (e) {
      setError(toApiError(e).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={mod !== null} onClose={onClose} title={mod ? `Level ${mod.level}: ${mod.title}` : 'Modul'}>
      {mod && (
        <div className="space-y-4">
          <p className="text-leaf/80">{mod.intro}</p>
          {mod.questions.map((q, i) => (
            <Area key={q} label={`${i + 1}. ${q}`} value={answers[i] ?? ''} onChange={(e) => setAnswers((a) => a.map((v, j) => (j === i ? e.target.value : v)))} maxLength={500} />
          ))}
          {error && <p role="alert" className="rounded-xl bg-red-100 p-2 text-sm text-red-900">{error}</p>}
          <Btn variant="zest" className="w-full" loading={busy} onClick={() => void submit()}>{mod.completed ? 'Perbarui refleksi' : 'Simpan refleksi'}</Btn>
        </div>
      )}
    </Modal>
  )
}

export default function LevelsPage() {
  const res = useResource('profile:levels', load)
  const [open, setOpen] = useState<LevelModule | null>(null)

  return (
    <>
      <PageHeader eyebrow="Level" title="Perjalanan levelmu" note="Kumpulkan XP dari misi dan scan sampah untuk menumbuhkan tanamanmu. Makin tinggi levelnya, makin sulit tantangannya." />
      <Async res={res} skeleton={<div className="space-y-5"><Skeleton className="h-64" />{[0, 1, 2].map((i) => <Skeleton key={i} className="h-40" />)}</div>}>
        {({ profile: p, levels, missions, modules }) => {
          const nextXp = p.next_level_xp
          const xpVal = nextXp == null ? 1 : Math.max(0, p.xp - p.level_min_xp)
          const xpMax = nextXp == null ? 1 : Math.max(1, nextXp - p.level_min_xp)
          return (
            <div className="space-y-5">
              <Card tone="leaf">
                <div className="grid items-center gap-4 sm:grid-cols-[1fr_auto]">
                  <div>
                    <Pill tone="zest">Level {p.level} dari {levels.length}</Pill>
                    <h2 className="mt-3 font-display text-4xl font-extrabold">{p.level_name}</h2>
                    <div className="mt-5 max-w-md">
                      <ProgressBar tone="zest" label="Progres XP menuju level berikutnya" value={xpVal} max={xpMax} />
                      <p className="mt-2 text-sm text-white/85">
                        <b className="text-zest"><CountUp value={p.xp} /> XP</b>
                        {p.next_level_xp == null ? ' · kamu sudah di level tertinggi' : ` · butuh ${num(p.next_level_xp)} XP untuk level ${p.level + 1}, kurang ${num(Math.max(0, p.next_level_xp - p.xp))} XP lagi`}
                      </p>
                    </div>
                  </div>
                  <PlantLevel level={p.level} className="mx-auto size-36 text-zest sm:size-44" />
                </div>
              </Card>

              <ol aria-label="Daftar level" className="space-y-5">
                {levels.map((l, i) => {
                  const reached = p.level >= l.level
                  const current = p.level === l.level
                  const prev = levels[i - 1]
                  const unlocked = missions.filter((m) => m.level_required === l.level)
                  const mod = modules.find((m) => m.level === l.level)
                  const diffLabel = DIFFICULTY[Math.min(DIFFICULTY.length - 1, Math.max(0, l.level - 1))]
                  return (
                    <li key={l.level}>
                      <Card tone={current ? 'zest' : 'white'} lift style={{ ['--i' as string]: i }} className={reached ? '' : 'opacity-85'}>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                          <div className="flex items-center gap-3">
                            <span className={`flex size-12 shrink-0 items-center justify-center rounded-full border-2 border-leaf font-display text-xl font-extrabold ${reached ? 'bg-leaf text-zest' : 'bg-white'}`}>
                              {reached && !current ? <Icon name="check" /> : l.level}
                            </span>
                            <div>
                              <h3 className="font-display text-2xl font-extrabold">{l.name}</h3>
                              <p className="text-sm font-semibold text-leaf/80">
                                {l.min_xp === 0 ? 'Level awal' : `Butuh ${num(l.min_xp)} XP`}
                                {prev && ` · +${num(l.min_xp - prev.min_xp)} XP dari level ${prev.level}`}
                              </p>
                            </div>
                          </div>
                          {current ? <Pill tone="leaf">Level saat ini</Pill> : reached ? <Pill tone="soft">Tercapai</Pill> : <Pill tone="white"><Icon name="lock" className="size-3.5" /> Terkunci</Pill>}
                        </div>

                        <div className="mt-4 flex flex-wrap items-center gap-2 text-sm font-semibold" role="img" aria-label={`Tingkat kesulitan: ${diffLabel}`}>
                          <span>Kesulitan</span>
                          <span aria-hidden="true" className="flex gap-1">
                            {DIFFICULTY.map((_, k) => <span key={k} className={`h-2.5 w-6 rounded-full border-2 border-leaf ${k <= i ? 'bg-leaf' : 'bg-white'}`} />)}
                          </span>
                          <span className="text-leaf/80">{diffLabel}</span>
                        </div>

                        <div className="mt-4 grid gap-4 md:grid-cols-2">
                          <div className="min-w-0">
                            <p className="font-display font-bold">Misi yang terbuka</p>
                            {unlocked.length === 0 ? (
                              <p className="mt-1 text-sm text-leaf/80">Belum ada misi khusus di level ini.</p>
                            ) : (
                              <ul className="mt-1 space-y-1 text-sm">
                                {unlocked.map((m) => <li key={m.id} className="flex justify-between gap-3"><span className="truncate">{m.title}</span><b className="shrink-0 tabular-nums">+{m.xp_reward} XP</b></li>)}
                              </ul>
                            )}
                          </div>
                          {mod && (
                            <div className="rounded-2xl border-2 border-leaf/25 p-3">
                              <p className="flex items-center gap-2 font-display font-bold"><Icon name="book" className="size-5" /> Modul pengantar</p>
                              <p className="mt-1 text-sm text-leaf/80">{mod.title}: refleksi diri sebelum mulai.</p>
                              <Btn small className="mt-3" variant={mod.completed ? 'ghost' : 'primary'} disabled={!reached} onClick={() => setOpen(mod)}>
                                {!reached ? <><Icon name="lock" className="size-4" /> Terbuka di level {l.level}</> : mod.completed ? 'Lihat atau ubah jawaban' : 'Isi refleksi'}
                              </Btn>
                            </div>
                          )}
                        </div>
                      </Card>
                    </li>
                  )
                })}
              </ol>
            </div>
          )
        }}
      </Async>
      <Reflection mod={open} onClose={() => setOpen(null)} onSaved={() => invalidate('profile:levels')} />
    </>
  )
}
