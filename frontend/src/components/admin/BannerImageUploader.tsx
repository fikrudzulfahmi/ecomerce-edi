import { useRef, useState, type ChangeEvent, type DragEvent } from 'react'
import { ImagePlus, Link2, Loader2, Move, RefreshCw, Trash2 } from 'lucide-react'
import { fetchAdminProductImageBlob, uploadProductImage } from '../../api/admin'
import { extractErrorMessage } from '../../lib/errors'
import { compressImage, formatFileSize } from '../../lib/image-compress'
import { ImagePositionModal } from './ImagePositionModal'

interface BannerImageUploaderProps {
  image: string
  onChange: (next: string) => void
  onUploadingChange?: (uploading: boolean) => void
}

function getUploadError(err: unknown): string {
  const apiMessage = extractErrorMessage(err)
  if (apiMessage !== 'Terjadi kesalahan. Silakan coba lagi.') return apiMessage
  if (err instanceof Error && err.message) return err.message
  return apiMessage
}

function extractStoredFilename(url: string): string | null {
  try {
    const parsed = new URL(url, window.location.origin)
    const match = parsed.pathname.match(/\/storage\/products\/([A-Za-z0-9._-]+)$/)
    return match ? match[1] : null
  } catch {
    return null
  }
}

export function BannerImageUploader({
  image,
  onChange,
  onUploadingChange,
}: BannerImageUploaderProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [uploading, setUploading] = useState(false)
  const [loadingExisting, setLoadingExisting] = useState(false)
  const [pendingFile, setPendingFile] = useState<{ file: File; origSize: number; allowSkip: boolean } | null>(null)
  const [stats, setStats] = useState<{ originalSize: number; compressedSize: number } | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [showUrlInput, setShowUrlInput] = useState(false)
  const [urlDraft, setUrlDraft] = useState('')

  const uploadSingle = async (fileToUpload: File, originalSize: number) => {
    setUploading(true)
    setError(null)
    onUploadingChange?.(true)

    try {
      const compressed = await compressImage(fileToUpload)
      const uploaded = await uploadProductImage(compressed.file)
      onChange(uploaded.url)
      setStats({ originalSize, compressedSize: uploaded.size })
      setPendingFile(null)
    } catch (err) {
      setError(getUploadError(err))
      setPendingFile(null)
    } finally {
      setUploading(false)
      onUploadingChange?.(false)
    }
  }

  const handleSelectedFiles = (fileList: FileList | File[]) => {
    const file = Array.from(fileList).find((f) => f.type.startsWith('image/'))
    if (inputRef.current) {
      inputRef.current.value = ''
    }
    if (!file) {
      setError('Pilih file gambar yang valid (JPG, PNG, WebP, atau GIF).')
      return
    }
    setError(null)
    setPendingFile({ file, origSize: file.size, allowSkip: true })
  }

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    if (e.target.files && e.target.files.length > 0) {
      handleSelectedFiles(e.target.files)
    }
  }

  const handleDrop = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault()
    setDragging(false)
    if (uploading || loadingExisting) return
    if (e.dataTransfer.files.length > 0) {
      handleSelectedFiles(e.dataTransfer.files)
    }
  }

  const handleOpenReposition = async () => {
    if (!image || uploading || loadingExisting) return
    setError(null)
    setLoadingExisting(true)

    try {
      const storedFilename = extractStoredFilename(image)
      let blob: Blob
      if (storedFilename) {
        blob = await fetchAdminProductImageBlob(storedFilename)
      } else {
        let res: Response
        try {
          res = await fetch(image)
        } catch {
          throw new Error(
            'Gambar dari URL eksternal tidak mengizinkan edit langsung (CORS). Silakan unggah file gambar dari perangkat.',
          )
        }
        if (!res.ok) {
          throw new Error('Gagal memuat gambar untuk diatur posisinya.')
        }
        blob = await res.blob()
      }

      if (!blob.type.startsWith('image/')) {
        throw new Error('File gambar tidak valid untuk diedit.')
      }

      const loadedFile = new File([blob], storedFilename || 'banner.png', { type: blob.type })
      setPendingFile({
        file: loadedFile,
        origSize: stats?.originalSize ?? blob.size,
        allowSkip: false,
      })
    } catch (err) {
      setError(getUploadError(err))
    } finally {
      setLoadingExisting(false)
    }
  }

  const handleApplyUrl = () => {
    const trimmed = urlDraft.trim()
    if (!trimmed) return
    try {
      const parsed = new URL(trimmed)
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        setError('URL gambar harus diawali http:// atau https://')
        return
      }
    } catch {
      setError('Format URL gambar tidak valid.')
      return
    }
    setError(null)
    setStats(null)
    onChange(trimmed)
    setUrlDraft('')
    setShowUrlInput(false)
  }

  return (
    <div className="space-y-2.5">
      <input
        ref={inputRef}
        type="file"
        accept="image/*"
        onChange={handleFileChange}
        disabled={uploading || loadingExisting}
        className="hidden"
      />

      {image ? (
        <div className="overflow-hidden rounded-xl border border-cream-darker bg-white">
          <div className="aspect-[16/7] w-full bg-navy">
            <img src={image} alt="Gambar banner" className="h-full w-full object-cover" />
          </div>
          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-cream-darker bg-cream/40 px-3 py-2">
            <div className="text-xs text-ink-muted">
              {stats ? (
                <>
                  {formatFileSize(stats.originalSize)} →{' '}
                  <span className="font-semibold text-green-700">{formatFileSize(stats.compressedSize)}</span>
                </>
              ) : (
                <span>Gambar banner terpasang</span>
              )}
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
              <button
                type="button"
                disabled={uploading || loadingExisting}
                onClick={() => void handleOpenReposition()}
                className="inline-flex items-center gap-1 rounded-md border border-cream-darker bg-white px-2.5 py-1 text-xs font-medium text-navy hover:bg-cream-dark disabled:opacity-50"
              >
                {loadingExisting ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Move className="h-3.5 w-3.5" />}
                Atur Posisi
              </button>
              <button
                type="button"
                disabled={uploading || loadingExisting}
                onClick={() => inputRef.current?.click()}
                className="inline-flex items-center gap-1 rounded-md border border-cream-darker bg-white px-2.5 py-1 text-xs font-medium text-ink hover:bg-cream-dark disabled:opacity-50"
              >
                <RefreshCw className="h-3.5 w-3.5" />
                Ganti
              </button>
              <button
                type="button"
                disabled={uploading || loadingExisting}
                onClick={() => {
                  onChange('')
                  setStats(null)
                }}
                className="inline-flex items-center gap-1 rounded-md border border-red-200 bg-white px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50 disabled:opacity-50"
              >
                <Trash2 className="h-3.5 w-3.5" />
                Hapus
              </button>
            </div>
          </div>
        </div>
      ) : (
        <div
          role="button"
          tabIndex={0}
          onClick={() => !uploading && inputRef.current?.click()}
          onKeyDown={(e) => {
            if ((e.key === 'Enter' || e.key === ' ') && !uploading) {
              e.preventDefault()
              inputRef.current?.click()
            }
          }}
          onDragOver={(e) => {
            e.preventDefault()
            if (!uploading) setDragging(true)
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={handleDrop}
          className={`flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center transition ${
            dragging
              ? 'border-navy bg-cream-dark/50'
              : 'border-cream-darker bg-cream/30 hover:border-navy/60 hover:bg-cream-dark/30'
          } ${uploading ? 'cursor-wait opacity-75' : ''}`}
        >
          {uploading ? (
            <div className="flex flex-col items-center gap-2 text-navy">
              <Loader2 className="h-6 w-6 animate-spin" />
              <p className="text-sm font-medium">Mengompres &amp; mengunggah gambar banner...</p>
            </div>
          ) : (
            <div className="flex flex-col items-center gap-1.5">
              <ImagePlus className="h-6 w-6 text-navy" />
              <p className="text-sm font-medium text-navy">Klik atau seret gambar banner ke sini (opsional)</p>
              <p className="text-xs text-ink-muted">
                Otomatis dikompres maks. 500 KB tanpa mengurangi kualitas (JPG, PNG, WebP)
              </p>
            </div>
          )}
        </div>
      )}

      {error && <p className="text-xs font-medium text-red-600">{error}</p>}

      <div>
        <button
          type="button"
          onClick={() => setShowUrlInput((prev) => !prev)}
          className="inline-flex items-center gap-1 text-xs font-medium text-ink-muted hover:text-navy"
        >
          <Link2 className="h-3.5 w-3.5" />
          {showUrlInput ? 'Tutup input URL' : '+ Pakai URL gambar'}
        </button>

        {showUrlInput && (
          <div className="mt-2 flex gap-2">
            <input
              type="url"
              value={urlDraft}
              onChange={(e) => setUrlDraft(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault()
                  handleApplyUrl()
                }
              }}
              placeholder="https://contoh.com/banner.jpg"
              className="flex-1 rounded-lg border border-cream-darker px-3 py-1.5 text-sm focus:border-navy focus:outline-none"
            />
            <button
              type="button"
              onClick={handleApplyUrl}
              className="rounded-lg border border-cream-darker bg-cream px-3 py-1.5 text-xs font-semibold text-navy hover:bg-cream-dark"
            >
              Pakai
            </button>
          </div>
        )}
      </div>

      {pendingFile && (
        <ImagePositionModal
          key={`${pendingFile.file.name}-${pendingFile.file.size}-${pendingFile.file.lastModified}`}
          file={pendingFile.file}
          aspectRatio={16 / 7}
          title="Atur Posisi Gambar Banner"
          confirmLabel="Terapkan & Upload"
          allowSkip={pendingFile.allowSkip}
          busy={uploading}
          onCancel={() => !uploading && setPendingFile(null)}
          onSkip={
            pendingFile.allowSkip
              ? () => void uploadSingle(pendingFile.file, pendingFile.origSize)
              : undefined
          }
          onConfirm={(framedFile) => uploadSingle(framedFile, pendingFile.origSize)}
        />
      )}
    </div>
  )
}
