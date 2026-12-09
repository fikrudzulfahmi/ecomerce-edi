import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Eye, EyeOff, Link2, Send, Settings, Store, Truck } from 'lucide-react'
import { fetchSettings, setupTelegramWebhook, testTelegramBot, updateSettings } from '../../api/admin'
import type { AdminSettings as AdminSettingsData } from '../../lib/types'
import { extractErrorMessage } from '../../lib/errors'
import { formatRupiah } from '../../lib/format'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Skeleton } from '../../components/ui/Skeleton'

export function AdminSettings() {
  const queryClient = useQueryClient()
  const { data: settings, isLoading } = useQuery({ queryKey: ['admin-settings'], queryFn: fetchSettings })
  const [draft, setDraft] = useState<Partial<AdminSettingsData>>({})
  const [saved, setSaved] = useState(false)
  const [courierNotice, setCourierNotice] = useState<string | null>(null)
  const [saveError, setSaveError] = useState<string | null>(null)
  const [botTokenDraft, setBotTokenDraft] = useState('')
  const [clearTokenDraft, setClearTokenDraft] = useState(false)
  const [showBotToken, setShowBotToken] = useState(false)
  const [tgBusy, setTgBusy] = useState<'webhook' | 'test' | null>(null)
  const [tgFeedback, setTgFeedback] = useState<{ variant: 'success' | 'error'; text: string } | null>(null)

  const value = (key: keyof AdminSettingsData): string => {
    const local = draft[key]
    if (local !== undefined) return String(local)
    const remote = settings?.[key]
    return remote === undefined || remote === null ? '' : String(remote)
  }

  const set = (key: keyof AdminSettingsData, next: string) => setDraft((prev) => ({ ...prev, [key]: next }))

  const telegramEnabled =
    draft.telegram_enabled !== undefined ? draft.telegram_enabled : (settings?.telegram_enabled ?? true)
  const hasStoredToken = !clearTokenDraft && (settings?.telegram_has_token ?? false)

  const availableCouriers = settings?.available_couriers ?? []
  const activeCouriers: string[] =
    draft.enabled_couriers ?? settings?.enabled_couriers ?? availableCouriers.map((c) => c.code)

  const toggleCourier = (code: string) => {
    setCourierNotice(null)
    const exists = activeCouriers.includes(code)
    if (exists && activeCouriers.length <= 1) {
      setCourierNotice('Minimal 1 kurir harus aktif.')
      return
    }
    const next = exists
      ? activeCouriers.filter((item) => item !== code)
      : availableCouriers
          .map((item) => item.code)
          .filter((item) => item === code || activeCouriers.includes(item))

    setDraft((prev) => ({ ...prev, enabled_couriers: next }))
  }

  const enableAllCouriers = () => {
    setCourierNotice(null)
    setDraft((prev) => ({
      ...prev,
      enabled_couriers: availableCouriers.map((item) => item.code),
    }))
  }

  const buildPayload = () => ({
    handling_fee: Number(value('handling_fee')) || 0,
    store_name: value('store_name'),
    store_tagline: value('store_tagline'),
    store_email: value('store_email'),
    store_phone: value('store_phone'),
    store_whatsapp: value('store_whatsapp'),
    store_address: value('store_address'),
    store_hours: value('store_hours'),
    store_refund_days: Number(value('store_refund_days')) || 0,
    enabled_couriers: activeCouriers,
    telegram_enabled: telegramEnabled,
    telegram_admin_chat_ids: value('telegram_admin_chat_ids'),
    ...(botTokenDraft.trim() !== '' ? { telegram_bot_token: botTokenDraft.trim() } : {}),
    ...(clearTokenDraft ? { telegram_clear_token: true } : {}),
  })

  const mutation = useMutation({
    mutationFn: () => updateSettings(buildPayload()),
    onSuccess: () => {
      setDraft({})
      setBotTokenDraft('')
      setClearTokenDraft(false)
      setSaveError(null)
      setCourierNotice(null)
      queryClient.invalidateQueries({ queryKey: ['admin-settings'] })
      queryClient.invalidateQueries({ queryKey: ['store-profile'] })
      setSaved(true)
      setTimeout(() => setSaved(false), 2500)
    },
    onError: (err) => {
      setSaveError(extractErrorMessage(err))
    },
  })

  const runTelegramAction = async (action: 'webhook' | 'test') => {
    setTgBusy(action)
    setTgFeedback(null)
    try {
      await updateSettings(buildPayload())
      setDraft({})
      setBotTokenDraft('')
      setClearTokenDraft(false)

      if (action === 'webhook') {
        const res = await setupTelegramWebhook()
        const botLabel = res.bot_username ? ` (${res.bot_username})` : ''
        setTgFeedback({ variant: 'success', text: `${res.message}${botLabel}` })
      } else {
        const res = await testTelegramBot()
        const botLabel = res.bot_username ? ` (${res.bot_username})` : ''
        setTgFeedback({ variant: 'success', text: `${res.message}${botLabel}` })
      }
      await queryClient.invalidateQueries({ queryKey: ['admin-settings'] })
    } catch (err) {
      setTgFeedback({ variant: 'error', text: extractErrorMessage(err) })
    } finally {
      setTgBusy(null)
    }
  }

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
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Truck className="h-5 w-5 text-navy" />
                <h2 className="text-lg font-bold">Kurir Pengiriman</h2>
              </div>
              <div className="flex items-center gap-2">
                <span className="rounded-full bg-cream-dark px-2.5 py-0.5 text-xs font-medium text-ink-muted">
                  {activeCouriers.length} / {availableCouriers.length} aktif
                </span>
                {activeCouriers.length < availableCouriers.length && (
                  <button
                    type="button"
                    onClick={enableAllCouriers}
                    className="text-xs font-semibold text-navy hover:underline"
                  >
                    Aktifkan semua
                  </button>
                )}
              </div>
            </div>
            <p className="mt-1 text-sm text-ink-muted">
              Pilih kurir yang tampil ke pembeli saat checkout. Kurir yang dimatikan tidak akan muncul di pilihan ongkir.
            </p>

            <div className="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              {availableCouriers.map((courier) => {
                const enabled = activeCouriers.includes(courier.code)
                return (
                  <button
                    key={courier.code}
                    type="button"
                    role="switch"
                    aria-checked={enabled}
                    onClick={() => toggleCourier(courier.code)}
                    className={`flex items-center justify-between rounded-xl border px-3.5 py-2.5 text-left transition ${
                      enabled
                        ? 'border-navy/40 bg-navy/5'
                        : 'border-cream-darker bg-cream/30 opacity-75 hover:opacity-100'
                    }`}
                  >
                    <div className="min-w-0 pr-2">
                      <p className="truncate text-sm font-semibold text-ink">{courier.name}</p>
                      <p className="text-xs text-ink-muted">{courier.code}</p>
                    </div>
                    <span
                      className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition ${
                        enabled ? 'bg-navy' : 'bg-cream-darker'
                      }`}
                    >
                      <span
                        className={`inline-block h-3.5 w-3.5 rounded-full bg-white shadow transition-transform ${
                          enabled ? 'translate-x-4.5' : 'translate-x-1'
                        }`}
                      />
                    </span>
                  </button>
                )
              })}
            </div>

            {courierNotice && <p className="mt-3 text-xs font-medium text-orange-dark">{courierNotice}</p>}
          </div>

          <div className="max-w-lg rounded-2xl border border-cream-darker/60 bg-white p-6 shadow-card">
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Send className="h-5 w-5 text-navy" />
                <h2 className="text-lg font-bold">Bot Telegram (Notifikasi &amp; Resi)</h2>
              </div>
              <button
                type="button"
                role="switch"
                aria-checked={telegramEnabled}
                onClick={() => setDraft((prev) => ({ ...prev, telegram_enabled: !telegramEnabled }))}
                className="flex items-center gap-2"
              >
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-semibold ${
                    telegramEnabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'
                  }`}
                >
                  {telegramEnabled ? 'Aktif' : 'Nonaktif'}
                </span>
                <span
                  className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition ${
                    telegramEnabled ? 'bg-navy' : 'bg-cream-darker'
                  }`}
                >
                  <span
                    className={`inline-block h-3.5 w-3.5 rounded-full bg-white shadow transition-transform ${
                      telegramEnabled ? 'translate-x-4.5' : 'translate-x-1'
                    }`}
                  />
                </span>
              </button>
            </div>
            <p className="mt-1 text-sm text-ink-muted">
              Kirim notifikasi pesanan dibayar / COD beserta tombol cetak resi langsung ke Telegram admin.
            </p>

            <div className="mt-4 space-y-4">
              <div>
                <div className="mb-1 flex items-center justify-between gap-2">
                  <label className="text-sm font-medium text-ink">Token Bot (@BotFather)</label>
                  {hasStoredToken && (
                    <button
                      type="button"
                      onClick={() => {
                        setClearTokenDraft(true)
                        setBotTokenDraft('')
                      }}
                      className="text-xs font-medium text-red-600 hover:underline"
                    >
                      Hapus token
                    </button>
                  )}
                </div>
                <div className="relative">
                  <input
                    type={showBotToken ? 'text' : 'password'}
                    value={botTokenDraft}
                    onChange={(e) => {
                      setBotTokenDraft(e.target.value)
                      if (e.target.value !== '') setClearTokenDraft(false)
                    }}
                    placeholder={
                      hasStoredToken
                        ? `Tersimpan: ${settings?.telegram_token_masked || '•••••'} (isi baru untuk ganti bot)`
                        : '123456789:AA...'
                    }
                    className={`${inputClass} pr-10`}
                    autoComplete="off"
                  />
                  <button
                    type="button"
                    onClick={() => setShowBotToken((prev) => !prev)}
                    aria-label={showBotToken ? 'Sembunyikan token' : 'Lihat token'}
                    className="absolute inset-y-0 right-0 flex items-center px-3 text-ink-muted hover:text-navy"
                  >
                    {showBotToken ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                  </button>
                </div>
                {clearTokenDraft && (
                  <p className="mt-1 text-xs text-orange-dark">
                    Token tersimpan akan dihapus saat disimpan.
                  </p>
                )}
              </div>

              <div>
                <label className="mb-1 block text-sm font-medium text-ink">Chat ID Admin</label>
                <input
                  value={value('telegram_admin_chat_ids')}
                  onChange={(e) => set('telegram_admin_chat_ids', e.target.value)}
                  placeholder="Contoh: 123456789 atau 123456789, 987654321"
                  className={inputClass}
                />
                <p className="mt-1 text-xs text-ink-muted">
                  Cek Chat ID Anda lewat @userinfobot di Telegram, lalu kirim /start ke bot toko sekali agar bot bisa mengirim pesan.
                </p>
              </div>

              <div className="rounded-xl border border-cream-darker bg-cream/40 p-3 text-xs text-ink-muted">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-medium text-ink">Webhook Telegram</span>
                  <span
                    className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                      settings?.telegram_webhook_configured
                        ? 'bg-green-100 text-green-700'
                        : 'bg-orange/15 text-orange-dark'
                    }`}
                  >
                    {settings?.telegram_webhook_configured ? 'Secret siap' : 'Belum dipasang'}
                  </span>
                </div>
                {settings?.telegram_webhook_url && (
                  <p className="mt-1 break-all font-mono text-[11px]">{settings.telegram_webhook_url}</p>
                )}
              </div>

              <div className="flex flex-wrap gap-2">
                <Button
                  type="button"
                  variant="secondary"
                  loading={tgBusy === 'webhook'}
                  disabled={tgBusy !== null || mutation.isPending}
                  onClick={() => void runTelegramAction('webhook')}
                >
                  <Link2 className="h-4 w-4" />
                  Pasang Webhook
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  loading={tgBusy === 'test'}
                  disabled={tgBusy !== null || mutation.isPending}
                  onClick={() => void runTelegramAction('test')}
                >
                  <Send className="h-4 w-4" />
                  Kirim Pesan Tes
                </Button>
              </div>

              {tgFeedback && <Alert variant={tgFeedback.variant}>{tgFeedback.text}</Alert>}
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

          {saveError && (
            <div className="max-w-lg">
              <Alert variant="error">{saveError}</Alert>
            </div>
          )}
          {saved && <p className="text-sm font-medium text-green-700">✓ Tersimpan.</p>}
          <Button onClick={() => mutation.mutate()} loading={mutation.isPending}>
            Simpan
          </Button>
        </div>
      )}
    </div>
  )
}
