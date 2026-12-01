import type { ReactNode } from 'react'
import { Container } from './Container'

interface LegalPageProps {
  title: string
  updatedAt?: string
  intro?: ReactNode
  children: ReactNode
}

/** Kerangka halaman statis: FAQ, kebijakan refund, S&K, kontak. */
export function LegalPage({ title, updatedAt = 'Desember 2026', intro, children }: LegalPageProps) {
  return (
    <Container className="py-10">
      <article className="mx-auto max-w-3xl">
        <h1 className="text-3xl font-bold text-navy">{title}</h1>
        <p className="mt-1 text-xs uppercase tracking-wide text-ink-muted">Terakhir diperbarui: {updatedAt}</p>
        {intro && <div className="mt-4 text-sm leading-relaxed text-ink-muted">{intro}</div>}

        <div className="mt-8 space-y-6 text-sm leading-relaxed text-ink-muted [&_a]:font-medium [&_a]:text-navy [&_a]:underline [&_h2]:text-base [&_h2]:font-bold [&_h2]:text-ink [&_li]:ml-5 [&_li]:list-disc [&_li]:pl-1 [&_ul]:space-y-1.5">
          {children}
        </div>
      </article>
    </Container>
  )
}
