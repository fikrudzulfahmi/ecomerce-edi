import { useRef, useState, type ChangeEvent, type DragEvent } from 'react'
import { ImagePlus, Link2, Loader2, Move, Star, X } from 'lucide-react'
import { fetchAdminProductImageBlob, uploadProductImage } from '../../api/admin'
import { extractErrorMessage } from '../../lib/errors'
import { compressImage, formatFileSize } from '../../lib/image-compress'
import { ImagePositionModal } from './ImagePositionModal'

interface ImageStats {
  originalSize: number
  compressedSize: number
}

interface PendingPositionEdit {
  file: File
  replaceIndex: number | null
  originalFileSize?: number
}

interface ProductImageUploaderProps {
  images: string[]
  onChange: (next: string[]) => void
  onUploadingChange?: (uploading: boolean) => void
}

function getUploadError(err: unknown): string {
  const apiMessage = extractErrorMessage(err)
  if (apiMessage !== 'Terjadi kesalahan. Silakan coba lagi.') return apiMessage
  if (err instanceof Error && err.message) return err.message
  return apiMessage
}

function extractStoredProductFilename(url: string): string | null {
  try {
    const parsed = new URL(url, window.location.origin)
    const match = parsed.pathname.match(/\/storage\/products\/([A-Za-z0-9._-]+)$/)
    return match ? match[1] : null
  } catch {
    return null
  }
}

export function ProductImageUploader({
  images,
  onChange,
  onUploadingChange,
}: ProductImageUploaderProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [progress, setProgress] = useState<{ current: number; total: number } | null>(null)
  const [loadingIndex, setLoadingIndex] = useState<number | null>(null)
  const [modalBusy, setModalBusy] = useState(false)
  const [pendingEdit, setPendingEdit] = useState<PendingPositionEdit | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [statsByUrl, setStatsByUrl] = useState<Record<string, ImageStats>>({})
  const [showUrlInput, setShowUrlInput] = useState(false)
  const [urlDraft, setUrlDraft] = useState('')

  const uploadBatch = async (files: File[]) => {
    setError(null)
    onUploadingChange?.(true)
    const nextImages = [...images]

    try {
      for (let i = 0; i < files.length; i++) {
        setProgress({ current: i + 1, total: files.length })
        const compressed = await compressImage(files[i])
        const uploaded = await uploadProductImage(compressed.file)

        if (!nextImages.includes(uploaded.url)) {
          nextImages.push(uploaded.url)
        }

        setStatsByUrl((prev) => ({
          ...prev,
          [uploaded.url]: {
            originalSize: compressed.originalSize,
            compressedSize: uploaded.size,
          },
        }))
        onChange([...nextImages])
      }
    } catch (err) {
      setError(getUploadError(err))
    } finally {
      setProgress(null)
      onUploadingChange?.(false)
    }
  }

  const handleSelectedFiles = (fileList: FileList | File[]) => {
    const files = Array.from(fileList).filter((f) => f.type.startsWith('image/'))
    if (inputRef.current) {
      inputRef.current.value = ''
    }

    if (files.length === 0) {
      setError('Pilih file gambar yang valid (JPG, PNG, WebP, atau GIF).')
      return
    }

    setError(null)

    if (files.length === 1) {
      setPendingEdit({
        file: files[0],
        replaceIndex: null,
        originalFileSize: files[0].size,
      })
      return
    }

    void uploadBatch(files)
  }

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    if (e.target.files && e.target.files.length > 0) {
      handleSelectedFiles(e.target.files)
    }
  }

  const handleDrop = (e: DragEvent<HTMLDivElement>) => {
    e.preventDefault()
    setDragging(false)
    if (progress || modalBusy) return
    if (e.dataTransfer.files.length > 0) {
      handleSelectedFiles(e.dataTransfer.files)
    }
  }

  const handleOpenReposition = async (index: number) => {
    const targetUrl = images[index]
    if (!targetUrl || loadingIndex !== null || progress !== null) return

    setError(null)
    setLoadingIndex(index)

    try {
      const storedFilename = extractStoredProductFilename(targetUrl)
      let blob: Blob
      if (storedFilename) {
        blob = await fetchAdminProductImageBlob(storedFilename)
      } else {
        let res: Response
        try {
          res = await fetch(targetUrl)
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

      const filename = storedFilename || `product-${index + 1}.png`
      const loadedFile = new File([blob], filename, { type: blob.type })

      setPendingEdit({
        file: loadedFile,
        replaceIndex: index,
        originalFileSize: statsByUrl[targetUrl]?.originalSize ?? blob.size,
      })
    } catch (err) {
      setError(getUploadError(err))
    } finally {
      setLoadingIndex(null)
    }
  }

  const handleConfirmPosition = async (framedFile: File) => {
    if (!pendingEdit) return
    setModalBusy(true)
    setError(null)
    onUploadingChange?.(true)

    try {
      const compressed = await compressImage(framedFile)
      const uploaded = await uploadProductImage(compressed.file)

      const nextImages = [...images]
      if (pendingEdit.replaceIndex !== null && pendingEdit.replaceIndex < nextImages.length) {
        nextImages[pendingEdit.replaceIndex] = uploaded.url
      } else if (!nextImages.includes(uploaded.url)) {
        nextImages.push(uploaded.url)
      }

      setStatsByUrl((prev) => ({
        ...prev,
        [uploaded.url]: {
          originalSize: pendingEdit.originalFileSize ?? compressed.originalSize,
          compressedSize: uploaded.size,
        },
      }))

      onChange(nextImages)
      setPendingEdit(null)
    } catch (err) {
      setError(getUploadError(err))
      setPendingEdit(null)
    } finally {
      setModalBusy(false)
      onUploadingChange?.(false)
    }
  }

  const handleSkipPosition = () => {
    if (!pendingEdit) return
    const originalFile = pendingEdit.file
    setPendingEdit(null)
    void uploadBatch([originalFile])
  }

  const handleRemove = (index: number) => {
    onChange(images.filter((_, idx) => idx !== index))
  }

  const handleMakePrimary = (index: number) => {
    if (index === 0) return
    const next = [...images]
    const [picked] = next.splice(index, 1)
    next.unshift(picked)
    onChange(next)
  }

  const handleAddUrl = () => {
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
    if (!images.includes(trimmed)) {
      onChange([...images, trimmed])
    }
    setUrlDraft('')
  }

  const isUploading = progress !== null || modalBusy

  return (
    <div className="space-y-3">
      <div
        role="button"
        tabIndex={0}
        onClick={() => !isUploading && inputRef.current?.click()}
        onKeyDown={(e) => {
          if ((e.key === 'Enter' || e.key === ' ') && !isUploading) {
            e.preventDefault()
            inputRef.current?.click()
          }
        }}
        onDragOver={(e) => {
          e.preventDefault()
          if (!isUploading) setDragging(true)
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={handleDrop}
        className={`flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed px-4 py-6 text-center transition ${
          dragging
            ? 'border-navy bg-cream-dark/50'
            : 'border-cream-darker bg-cream/30 hover:border-navy/60 hover:bg-cream-dark/30'
        } ${isUploading ? 'cursor-wait opacity-75' : ''}`}
      >
        <input
          ref={inputRef}
          type="file"
          accept="image/*"
          multiple
          onChange={handleFileChange}
          disabled={isUploading}
          className="hidden"
        />
        {progress ? (
          <div className="flex flex-col items-center gap-2 text-navy">
            <Loader2 className="h-6 w-6 animate-spin" />
            <p className="text-sm font-medium">
              Mengompres &amp; mengunggah {progress.current}/{progress.total}...
            </p>
          </div>
        ) : (
          <div className="flex flex-col items-center gap-1.5">
            <ImagePlus className="h-6 w-6 text-navy" />
            <p className="text-sm font-medium text-navy">
              Klik atau seret gambar ke sini
            </p>
            <p className="text-xs text-ink-muted">
              Otomatis dikompres maks. 500 KB tanpa mengurangi kualitas (JPG, PNG, WebP)
            </p>
          </div>
        )}
      </div>

      {error && <p className="text-xs font-medium text-red-600">{error}</p>}

      {images.length > 0 && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-5">
          {images.map((url, index) => {
            const stats = statsByUrl[url]
            const isLoadingThis = loadingIndex === index
            return (
              <div
                key={`${url}-${index}`}
                className="group relative flex flex-col overflow-hidden rounded-lg border border-cream-darker bg-white"
              >
                <div className="relative aspect-square bg-cream-dark">
                  <img
                    src={url}
                    alt={`Gambar produk ${index + 1}`}
                    className="h-full w-full object-cover"
                  />

                  {index === 0 ? (
                    <span className="absolute left-1.5 top-1.5 rounded bg-navy px-1.5 py-0.5 text-[10px] font-semibold text-white">
                      Utama
                    </span>
                  ) : (
                    <button
                      type="button"
                      onClick={() => handleMakePrimary(index)}
                      title="Jadikan gambar utama"
                      className="absolute left-1.5 top-1.5 flex items-center gap-0.5 rounded bg-white/90 px-1.5 py-0.5 text-[10px] font-medium text-navy shadow-sm hover:bg-white"
                    >
                      <Star className="h-2.5 w-2.5" />
                      Utama
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() => handleRemove(index)}
                    title="Hapus gambar"
                    aria-label="Hapus gambar"
                    className="absolute right-1.5 top-1.5 rounded-full bg-black/65 p-1 text-white hover:bg-red-600"
                  >
                    <X className="h-3 w-3" />
                  </button>
                </div>

                {stats && (
                  <div className="border-t border-cream-darker px-2 py-1 text-[10px] text-ink-muted">
                    {formatFileSize(stats.originalSize)} →{' '}
                    <span className="font-semibold text-green-700">
                      {formatFileSize(stats.compressedSize)}
                    </span>
                  </div>
                )}

                <button
                  type="button"
                  disabled={loadingIndex !== null || isUploading}
                  onClick={() => void handleOpenReposition(index)}
                  className="flex items-center justify-center gap-1 border-t border-cream-darker bg-cream/40 px-2 py-1.5 text-[11px] font-medium text-navy transition hover:bg-cream-dark disabled:opacity-50"
                >
                  {isLoadingThis ? (
                    <Loader2 className="h-3 w-3 animate-spin" />
                  ) : (
                    <Move className="h-3 w-3" />
                  )}
                  <span>Atur Posisi</span>
                </button>
              </div>
            )
          })}
        </div>
      )}

      <div>
        <button
          type="button"
          onClick={() => setShowUrlInput((prev) => !prev)}
          className="inline-flex items-center gap-1 text-xs font-medium text-ink-muted hover:text-navy"
        >
          <Link2 className="h-3.5 w-3.5" />
          {showUrlInput ? 'Tutup input URL' : '+ Tambah lewat URL'}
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
                  handleAddUrl()
                }
              }}
              placeholder="https://contoh.com/gambar.jpg"
              className="flex-1 rounded-md border border-cream-darker px-3 py-1.5 text-sm focus:border-navy focus:outline-none"
            />
            <button
              type="button"
              onClick={handleAddUrl}
              className="rounded-md border border-cream-darker bg-cream px-3 py-1.5 text-xs font-semibold text-navy hover:bg-cream-dark"
            >
              Tambah
            </button>
          </div>
        )}
      </div>

      {pendingEdit && (
        <ImagePositionModal
          key={`${pendingEdit.file.name}-${pendingEdit.file.size}-${pendingEdit.file.lastModified}-${pendingEdit.replaceIndex ?? 'new'}`}
          file={pendingEdit.file}
          allowSkip={pendingEdit.replaceIndex === null}
          confirmLabel={pendingEdit.replaceIndex === null ? 'Terapkan & Upload' : 'Simpan Posisi'}
          busy={modalBusy}
          onCancel={() => !modalBusy && setPendingEdit(null)}
          onSkip={pendingEdit.replaceIndex === null ? handleSkipPosition : undefined}
          onConfirm={handleConfirmPosition}
        />
      )}
    </div>
  )
}
