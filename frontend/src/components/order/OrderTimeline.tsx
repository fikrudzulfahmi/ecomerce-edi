import { CheckCircle2, Circle } from 'lucide-react'
import type { OrderEvent } from '../../lib/types'

function formatTime(iso: string) {
  return new Date(iso).toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

interface Props {
  events?: OrderEvent[]
  emptyText?: string
}

/**
 * Riwayat perjalanan pesanan: dari dibuat, dibayar, diproses, dikirim,
 * sampai diterima. Dipakai halaman pembeli dan admin.
 */
export function OrderTimeline({ events, emptyText = 'Belum ada riwayat.' }: Props) {
  if (!events || events.length === 0) {
    return <p className="mt-2 text-sm text-ink-muted">{emptyText}</p>
  }

  const lastIndex = events.length - 1

  return (
    <ol className="mt-4 space-y-0">
      {events.map((event, index) => {
        const isLast = index === lastIndex
        return (
          <li key={event.id} className="relative flex gap-3 pb-5 last:pb-0">
            {!isLast && (
              <span className="absolute left-[9px] top-5 h-full w-px bg-cream-darker" aria-hidden />
            )}
            {isLast ? (
              <CheckCircle2 className="relative z-10 h-5 w-5 shrink-0 text-green-600" />
            ) : (
              <Circle className="relative z-10 h-5 w-5 shrink-0 text-ink-muted/50" />
            )}
            <div className="-mt-0.5">
              <p className={`text-sm ${isLast ? 'font-bold text-navy' : 'font-medium text-ink'}`}>
                {event.title}
              </p>
              {event.description && (
                <p className="text-sm text-ink-muted">{event.description}</p>
              )}
              <p className="mt-0.5 text-xs text-ink-muted">{formatTime(event.at)}</p>
            </div>
          </li>
        )
      })}
    </ol>
  )
}
