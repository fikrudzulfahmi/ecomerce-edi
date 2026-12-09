import { useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bold, ImageOff, Italic, Pencil, Plus, Tag, Trash2, Underline } from 'lucide-react'
import {
  createBanner,
  deleteBanner,
  fetchAdminBanners,
  toggleBanner,
  updateBanner,
  type BannerInput,
} from '../../api/admin'
import { extractErrorMessage } from '../../lib/errors'
import type { Banner } from '../../lib/types'
import { BannerImageUploader } from '../../components/admin/BannerImageUploader'
import { BannerSubtitle } from '../../components/home/BannerSubtitle'

function stripBannerFormatting(text: string): string {
  return text
    .replace(/`([^`\n]+)`/g, '$1')
    .replace(/\*\*([^*\n]+)\*\*/g, '$1')
    .replace(/__([^_\n]+)__/g, '$1')
    .replace(/\*([^*\n]+)\*/g, '$1')
    .replace(/\s*\n+\s*/g, ' · ')
    .trim()
}
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Skeleton } from '../../components/ui/Skeleton'

const field =
  'w-full rounded-lg border border-cream-darker px-3 py-2 text-sm focus:border-navy focus:outline-none'
const label = 'mb-1 block text-sm font-medium text-ink'

function BannerForm({
  banner,
  onClose,
  onSaved,
}: {
  banner: Banner | null
  onClose: () => void
  onSaved: () => void
}) {
  const subtitleRef = useRef<HTMLTextAreaElement>(null)
  const [title, setTitle] = useState(banner?.title ?? '')
  const [subtitle, setSubtitle] = useState(banner?.subtitle ?? '')
  const [image, setImage] = useState(banner?.image ?? '')
  const [link, setLink] = useState(banner?.link ?? '')
  const [sortOrder, setSortOrder] = useState(banner ? String(banner.sort_order) : '0')
  const [uploadingImage, setUploadingImage] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const applyFormat = (prefix: string, suffix: string, fallbackText: string) => {
    const el = subtitleRef.current
    if (!el) {
      setSubtitle((prev) => `${prev}${prefix}${fallbackText}${suffix}`)
      return
    }

    const start = el.selectionStart ?? subtitle.length
    const end = el.selectionEnd ?? subtitle.length
    const selected = subtitle.slice(start, end)
    const content = selected || fallbackText
    const next = subtitle.slice(0, start) + prefix + content + suffix + subtitle.slice(end)
    setSubtitle(next)

    const cursorStart = start + prefix.length
    const cursorEnd = cursorStart + content.length
    window.requestAnimationFrame(() => {
      el.focus()
      el.setSelectionRange(cursorStart, cursorEnd)
    })
  }

  const mutation = useMutation({
    mutationFn: () => {
      const input: BannerInput = {
        title: title || null,
        subtitle: subtitle || null,
        image: image || null,
        link: link || null,
        sort_order: Number(sortOrder) || 0,
      }
      return banner ? updateBanner(banner.id, input) : createBanner(input)
    },
    onSuccess: onSaved,
    onError: (e) => setError(extractErrorMessage(e)),
  })

  return (
    <div className="rounded-2xl border border-cream-darker bg-white p-6 shadow-card">
      <h3 className="text-lg font-bold">{banner ? 'Edit Banner' : 'Tambah Banner'}</h3>
      {error && (
        <div className="mt-3">
          <Alert variant="error">{error}</Alert>
        </div>
      )}

      <div className="mt-4 grid gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <label className={label}>Judul</label>
          <input
            className={field}
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            placeholder="Promo Akhir Tahun"
          />
        </div>

        <div className="sm:col-span-2">
          <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
            <label className="text-sm font-medium text-ink">Subjudul</label>
            <div className="flex flex-wrap items-center gap-1">
              <button
                type="button"
                onClick={() => applyFormat('**', '**', 'teks tebal')}
                title="Tebal (**teks**)"
                className="inline-flex items-center gap-1 rounded border border-cream-darker bg-cream/40 px-2 py-1 text-xs font-semibold text-ink hover:bg-cream-dark"
              >
                <Bold className="h-3.5 w-3.5" />
                Tebal
              </button>
              <button
                type="button"
                onClick={() => applyFormat('*', '*', 'teks miring')}
                title="Miring (*teks*)"
                className="inline-flex items-center gap-1 rounded border border-cream-darker bg-cream/40 px-2 py-1 text-xs font-medium text-ink hover:bg-cream-dark"
              >
                <Italic className="h-3.5 w-3.5" />
                Miring
              </button>
              <button
                type="button"
                onClick={() => applyFormat('__', '__', 'garis bawah')}
                title="Garis Bawah (__teks__)"
                className="inline-flex items-center gap-1 rounded border border-cream-darker bg-cream/40 px-2 py-1 text-xs font-medium text-ink hover:bg-cream-dark"
              >
                <Underline className="h-3.5 w-3.5" />
                Garis Bawah
              </button>
              <button
                type="button"
                onClick={() => applyFormat('`', '`', 'KODEPROMO')}
                title="Jadikan badge kode promo yang bisa langsung di-copy (`KODE`)"
                className="inline-flex items-center gap-1 rounded border border-orange/40 bg-orange/10 px-2 py-1 text-xs font-semibold text-orange-dark hover:bg-orange/20"
              >
                <Tag className="h-3.5 w-3.5" />
                Badge Salin
              </button>
            </div>
          </div>

          <textarea
            ref={subtitleRef}
            rows={3}
            className={field}
            value={subtitle}
            onChange={(e) => setSubtitle(e.target.value)}
            placeholder={'Diskon hingga **50%**!\nGunakan kode `PROMO50` saat checkout.'}
          />
          <p className="mt-1 text-xs text-ink-muted">
            Blok teks lalu klik tombol di atas (atau pakai <code className="rounded bg-cream-dark px-1">`KODE`</code> untuk badge promo yang bisa langsung di-copy pengunjung).
          </p>
        </div>

        <div className="sm:col-span-2">
          <label className={label}>Gambar Banner</label>
          <BannerImageUploader
            image={image}
            onChange={setImage}
            onUploadingChange={setUploadingImage}
          />
        </div>

        <div>
          <label className={label}>Link tujuan (opsional)</label>
          <input
            className={field}
            value={link}
            onChange={(e) => setLink(e.target.value)}
            placeholder="/products?category=buku"
          />
        </div>
        <div>
          <label className={label}>Urutan</label>
          <input
            className={field}
            type="number"
            value={sortOrder}
            onChange={(e) => setSortOrder(e.target.value)}
          />
        </div>
      </div>

      {(title || subtitle || image) && (
        <div className="mt-5">
          <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-ink-muted">
            Pratinjau Banner
          </p>
          <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-navy via-navy to-navy-light px-6 py-8 text-white shadow-card">
            {image && (
              <img
                src={image}
                alt=""
                className="absolute inset-0 h-full w-full object-cover opacity-40"
              />
            )}
            <div className="relative">
              {title && <h4 className="text-xl font-bold leading-tight text-white md:text-2xl">{title}</h4>}
              {subtitle && (
                <BannerSubtitle
                  text={subtitle}
                  className="mt-2 max-w-lg text-sm leading-relaxed text-white/90"
                />
              )}
              {link && (
                <span className="mt-4 inline-block rounded-full bg-orange px-5 py-2 text-xs font-semibold text-white">
                  Lihat Promo
                </span>
              )}
            </div>
          </div>
        </div>
      )}

      <div className="mt-5 flex justify-end gap-2">
        <button
          type="button"
          onClick={onClose}
          className="rounded-lg px-4 py-2 text-sm text-ink-muted hover:bg-cream-dark"
        >
          Batal
        </button>
        <Button
          onClick={() => mutation.mutate()}
          loading={mutation.isPending}
          disabled={uploadingImage}
        >
          Simpan
        </Button>
      </div>
    </div>
  )
}

export function AdminBanners() {
  const queryClient = useQueryClient()
  const { data: banners, isLoading } = useQuery({ queryKey: ['admin-banners'], queryFn: fetchAdminBanners })
  const [editing, setEditing] = useState<Banner | 'new' | null>(null)

  const del = useMutation({
    mutationFn: (id: number) => deleteBanner(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-banners'] }),
  })
  const toggle = useMutation({
    mutationFn: (id: number) => toggleBanner(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-banners'] }),
  })

  const startEdit = (target: Banner | 'new') => {
    setEditing(target)
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  return (
    <div>
      <div className="flex items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold">Banner / Slideshow</h1>
          <p className="mt-1 text-sm text-ink-muted">Promo, diskon, atau pengumuman di hero beranda.</p>
        </div>
        <Button type="button" onClick={() => startEdit('new')}>
          <Plus className="h-4 w-4" /> Tambah
        </Button>
      </div>

      {editing && (
        <div className="mt-6">
          <BannerForm
            key={editing === 'new' ? 'new' : editing.id}
            banner={editing === 'new' ? null : editing}
            onClose={() => setEditing(null)}
            onSaved={() => {
              setEditing(null)
              queryClient.invalidateQueries({ queryKey: ['admin-banners'] })
            }}
          />
        </div>
      )}

      <div className="mt-6 overflow-hidden rounded-2xl border border-cream-darker bg-white">
        {isLoading ? (
          <Skeleton className="h-40" />
        ) : banners && banners.length > 0 ? (
          <>
            {/* Tampilan kartu mobile agar aksi edit/hapus tidak terpotong */}
            <div className="divide-y divide-cream-darker md:hidden">
              {banners.map((b) => (
                <div key={b.id} className="space-y-3 p-4">
                  <div className="flex items-start gap-3">
                    <div className="h-12 w-20 shrink-0 overflow-hidden rounded border border-cream-darker bg-cream-dark">
                      {b.image ? (
                        <img src={b.image} alt={b.title || 'Banner'} className="h-full w-full object-cover" />
                      ) : (
                        <div className="flex h-full w-full items-center justify-center text-ink-muted">
                          <ImageOff className="h-4 w-4" />
                        </div>
                      )}
                    </div>
                    <div className="min-w-0 flex-1">
                      <p className="font-semibold text-ink">{b.title || '—'}</p>
                      {b.subtitle && (
                        <p className="mt-0.5 line-clamp-2 text-xs text-ink-muted">
                          {stripBannerFormatting(b.subtitle)}
                        </p>
                      )}
                      <p className="mt-1 text-[11px] text-ink-muted">Urutan: {b.sort_order}</p>
                    </div>
                  </div>
                  <div className="flex items-center justify-between gap-2 pt-1">
                    <button
                      type="button"
                      onClick={() => toggle.mutate(b.id)}
                      className={`rounded-full px-2.5 py-1 text-xs font-semibold ${
                        b.is_active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
                      }`}
                    >
                      {b.is_active ? 'Aktif' : 'Nonaktif'}
                    </button>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => startEdit(b)}
                        className="inline-flex items-center gap-1 rounded-md border border-cream-darker px-2.5 py-1 text-xs font-medium text-navy hover:bg-cream-dark"
                      >
                        <Pencil className="h-3.5 w-3.5" /> Edit
                      </button>
                      <button
                        type="button"
                        onClick={() => del.mutate(b.id)}
                        className="inline-flex items-center gap-1 rounded-md border border-red-200 px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50"
                      >
                        <Trash2 className="h-3.5 w-3.5" /> Hapus
                      </button>
                    </div>
                  </div>
                </div>
              ))}
            </div>

            {/* Tabel desktop */}
            <div className="hidden overflow-x-auto md:block">
              <table className="w-full text-sm">
                <thead className="bg-cream-dark/50 text-left text-xs uppercase text-ink-muted">
                  <tr>
                    <th className="px-4 py-3">Judul</th>
                    <th className="px-4 py-3">Subjudul</th>
                    <th className="px-4 py-3">Urutan</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-cream-darker">
                  {banners.map((b) => (
                    <tr key={b.id}>
                      <td className="px-4 py-3 font-medium">
                        <div className="flex items-center gap-3">
                          <div className="h-9 w-16 shrink-0 overflow-hidden rounded border border-cream-darker bg-cream-dark">
                            {b.image ? (
                              <img src={b.image} alt={b.title || 'Banner'} className="h-full w-full object-cover" />
                            ) : (
                              <div className="flex h-full w-full items-center justify-center text-ink-muted">
                                <ImageOff className="h-4 w-4" />
                              </div>
                            )}
                          </div>
                          <span>{b.title || '—'}</span>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-ink-muted">
                        <p className="line-clamp-2 max-w-xs">
                          {b.subtitle ? stripBannerFormatting(b.subtitle) : '—'}
                        </p>
                      </td>
                      <td className="px-4 py-3">{b.sort_order}</td>
                      <td className="px-4 py-3">
                        <button
                          type="button"
                          onClick={() => toggle.mutate(b.id)}
                          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${
                            b.is_active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
                          }`}
                        >
                          {b.is_active ? 'Aktif' : 'Nonaktif'}
                        </button>
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex justify-end gap-1">
                          <button
                            type="button"
                            onClick={() => startEdit(b)}
                            className="rounded-md p-2 text-ink-muted hover:bg-cream-dark"
                            title="Edit"
                            aria-label="Edit"
                          >
                            <Pencil className="h-4 w-4" />
                          </button>
                          <button
                            type="button"
                            onClick={() => del.mutate(b.id)}
                            className="rounded-md p-2 text-red-600 hover:bg-red-50"
                            title="Hapus"
                            aria-label="Hapus"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        ) : (
          <div className="p-10 text-center text-ink-muted">Belum ada banner. Tambahkan untuk menampilkan slideshow.</div>
        )}
      </div>
    </div>
  )
}
