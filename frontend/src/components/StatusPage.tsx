import { Link } from 'react-router-dom'

interface Props {
  code: string
  title: string
  body: string
}

export default function StatusPage({ code, title, body }: Props) {
  return (
    <main className="flex min-h-dvh flex-col items-center justify-center gap-4 bg-linear-to-b from-ink to-forest-900 px-6 text-center text-mist">
      <p className="font-display text-6xl font-extrabold tracking-[0.2em] text-zest sm:text-8xl">{code}</p>
      <h1 className="font-display text-3xl font-bold md:text-5xl">{title}</h1>
      <p className="max-w-md text-mist/85">{body}</p>
      <Link to="/" className="mt-4 inline-flex min-h-11 items-center rounded-full bg-zest px-7 py-3.5 font-semibold text-leaf transition-colors hover:bg-zest-soft">
        Kembali ke beranda
      </Link>
    </main>
  )
}
