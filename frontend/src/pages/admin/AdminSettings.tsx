import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Settings, Store } from 'lucide-react'
import { fetchSettings, updateSettings } from '../../api/admin'
import type { AdminSettings as AdminSettingsData } from '../../lib/types'
import { formatRupiah } from '../../lib/format'
import { Button } from '../../components/ui/Button'
import { Skeleton } from '../../components/ui/Skeleton'

export function AdminSettings() {
  const queryClient = useQueryClient()
  const { data: settings, isLoading } = useQuery({ queryKey: ['admin-settings'], queryFn: fetchSettings })
  const [draft, setDraft] = useState<Partial<AdminSettingsData>>({})
  const [saved, setSaved] = useState(false)

  const value = (key: keyof AdminSettingsData): string => {
    const local = draft[key]
    if (local !== undefined) return String(local)
    const remote = settings?.[key]
    return remote === undefined || remote === null ? '' : String(remote)
  }

  const set = (key: keyof AdminSettingsData, next: string) => setDraft((prev) => ({ ...prev, [key]: next }))

  const mutation = useMutation({
    mutationFn: () =>
      updateSettings({
        handling_fee: Number(value('handling_fee')) || 0,
        store_name: value('store_name'),
        store_tagline: value('store_tagline'),
        store_email: value('store_email'),
        store_phone: value('store_phone'),
        store_whatsapp: value('store_whatsapp'),
        store_address: value('store_address'),
        store_hours: value('store_hours'),
        store_refund_days: Number(value('store_refund_days')) || 0,
      }),
    onSuccess: () => {
      setDraft({})
      queryClient.invalidateQueries({ queryKey: ['admin-settings'] })
      queryClient.invalidateQueries({ queryKey: ['store-profile'] })
      setSaved(true)
      setTimeout(() => setSaved(false), 2500)
    },
  })

  const inputClass =
    'w-full rounded-xl border border-cream-darker px-3 py-2 text-sm focus:border-navy focus:outline-none'

  return (
    <div>
      <h1 className="text-2xl font-bold">Pengaturan</h1>
      <p className="mt-1 text-sm text-ink-muted">Pengaturan umum toko dan data kontak publik.</p>

      {isLoading ? (
        <Skeleton className="mt-6 h-64" />
      ) : (
        <div className="mt-6 space-y-6">
          <div className="max-w-lg rounded-2xl border border-cream-darker/60 bg-white p-6 shadow-card">
            <div className="flex items-center gap-2">
              <Settings className="h-5 w-5 text-navy" />
              <h2 className="text-lg font-bold">Biaya Penanganan</h2>
            </div>
            <p className="mt-1 text-sm text-ink-muted">Biaya tetap yang ditambahkan ke setiap pesanan.</p>
            <div className="mt-4">
              <label className="mb-1 block text-sm font-medium text-ink">Nominal (Rp)</label>
              <input
                type="number"
                min="0"
                value={value('handling_fee')}
                onChange={(e) => set('handling_fee', e.target.value)}
                className={inputClass}
              />
              <p className="mt-1 text-xs text-ink-muted">Saat ini: {formatRupiah(Number(value('handling_fee')) || 0)}</p>
            </div>
          </div>

          <div className="max-w-lg rounded-2xl border border-cream-darker/60 bg-white p-6 shadow-card">
            <div className="flex items-center gap-2">
              <Store className="h-5 w-5 text-navy" />
              <h2 className="text-lg font-bold">Profil Toko</h2>
            </div>
            <p className="mt-1 text-sm text-ink-muted">
              Dipakai di footer, halaman Kontak, FAQ, Kebijakan Refund, dan Syarat &amp; Ketentuan.
            </p>

            <div className="mt-4 space-y-4">
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Nama Toko</label>
                <input value={value('store_name')} onChange={(e) => set('store_name', e.target.value)} className={inputClass} />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Tagline</label>
                <input
                  value={value('store_tagline')}
                  onChange={(e) => set('store_tagline', e.target.value)}
                  className={inputClass}
                />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Email Layanan Pelanggan</label>
                <input
                  type="email"
                  value={value('store_email')}
                  onChange={(e) => set('store_email', e.target.value)}
                  placeholder="cs@domain.com"
                  className={inputClass}
                />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Telepon</label>
                <input
                  value={value('store_phone')}
                  onChange={(e) => set('store_phone', e.target.value)}
                  placeholder="+62 812 3456 7890"
                  className={inputClass}
                />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">WhatsApp</label>
                <input
                  value={value('store_whatsapp')}
                  onChange={(e) => set('store_whatsapp', e.target.value)}
                  placeholder="+62 812 3456 7890"
                  className={inputClass}
                />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Alamat Usaha</label>
                <textarea
                  value={value('store_address')}
                  onChange={(e) => set('store_address', e.target.value)}
                  rows={3}
                  placeholder="Jalan, nomor, kelurahan, kecamatan, kota, kode pos"
                  className={inputClass}
                />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Jam Layanan</label>
                <input value={value('store_hours')} onChange={(e) => set('store_hours', e.target.value)} className={inputClass} />
              </div>
              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Masa Refund (hari)</label>
                <input
                  type="number"
                  min="0"
                  max="90"
                  value={value('store_refund_days')}
                  onChange={(e) => set('store_refund_days', e.target.value)}
                  className={inputClass}
                />
              </div>
            </div>
          </div>

          {saved && <p className="text-sm font-medium text-green-700">✓ Tersimpan.</p>}
          <Button onClick={() => mutation.mutate()} loading={mutation.isPending}>
            Simpan
          </Button>
        </div>
      )}
    </div>
  )
}
