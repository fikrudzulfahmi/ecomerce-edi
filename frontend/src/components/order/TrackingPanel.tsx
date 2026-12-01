import { RefreshCw } from 'lucide-react'
import type { ShipmentTracking } from '../../lib/types'

function formatTime(iso: string | null) {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })
}

interface Props {
  tracking: ShipmentTracking | null
  onRefresh?: () => void
  refreshing?: boolean
  error?: string | null
}

/**
 * Daftar posisi paket dari kurir. Membaca shipments.tracking yang disimpan
 * backend (maks 10 menit) supaya tidak memanggil API kurir tiap render.
 */
export function TrackingPanel({ tracking, onRefresh, refreshing, error }: Props) {
  const checkpoints = tracking?.checkpoints ?? []

  return (
    <div className="mt-3 rounded-lg border border-cream-darker bg-cream/40 p-3">
      <div className="flex items-center justify-between gap-2">
        <p className="text-xs font-semibold uppercase tracking-wide text-ink-muted">
          Posisi paket
        </p>
        {onRefresh && (
          <button
            type="button"
            onClick={onRefresh}
            disabled={refreshing}
            className="flex items-center gap-1 text-xs font-semibold text-navy transition hover:text-orange-dark disabled:opacity-50"
          >
            <RefreshCw className={`h-3.5 w-3.5 ${refreshing ? 'animate-spin' : ''}`} /> Perbarui
          </button>
        )}
      </div>

      {error && <p className="mt-2 text-xs text-red-600">{error}</p>}

      {checkpoints.length === 0 && !error && (
        <p className="mt-2 text-sm text-ink-muted">
          {tracking
            ? 'Kurir belum mengirim riwayat perjalanan. Coba perbarui beberapa saat lagi.'
            : 'Tekan Perbarui untuk mengambil posisi paket terbaru.'}
        </p>
      )}

      {checkpoints.length > 0 && (
        <ul className="mt-2 space-y-2">
          {checkpoints.map((point, index) => (
            <li key={`${point.at ?? ''}-${index}`} className="flex gap-2 text-sm">
              <span
                className={`mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full ${
                  index === 0 ? 'bg-green-600' : 'bg-ink-muted/40'
                }`}
              />
              <div>
                <p className={index === 0 ? 'font-medium text-navy' : 'text-ink-muted'}>
                  {point.description}
                </p>
                {point.at && <p className="text-xs text-ink-muted">{formatTime(point.at)}</p>}
              </div>
            </li>
          ))}
        </ul>
      )}

      {tracking?.fetched_at && (
        <p className="mt-2 text-[11px] text-ink-muted">
          Diperbarui {formatTime(tracking.fetched_at)}
        </p>
      )}
    </div>
  )
}
