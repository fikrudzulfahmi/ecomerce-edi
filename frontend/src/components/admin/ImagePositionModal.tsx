import { useCallback, useEffect, useMemo, useRef, useState, type PointerEvent } from 'react'
import { Loader2, Maximize2, Minimize2, Move, RotateCcw, X, ZoomIn, ZoomOut } from 'lucide-react'
import { renderFramedImage } from '../../lib/image-compress'

interface ImagePositionModalProps {
  file: File
  aspectRatio?: number
  title?: string
  confirmLabel?: string
  allowSkip?: boolean
  busy?: boolean
  onCancel: () => void
  onSkip?: () => void
  onConfirm: (framedFile: File) => void | Promise<void>
}

export function ImagePositionModal({
  file,
  aspectRatio = 1,
  title = 'Atur Posisi Gambar (1:1)',
  confirmLabel = 'Terapkan & Upload',
  allowSkip = false,
  busy = false,
  onCancel,
  onSkip,
  onConfirm,
}: ImagePositionModalProps) {
  const frameRef = useRef<HTMLDivElement>(null)
  const dragStartRef = useRef<{
    pointerId: number
    startX: number
    startY: number
    origX: number
    origY: number
  } | null>(null)

  const previewUrl = useMemo(() => URL.createObjectURL(file), [file])
  const [frameSize, setFrameSize] = useState<{ w: number; h: number }>({
    w: aspectRatio === 1 ? 300 : 360,
    h: aspectRatio === 1 ? 300 : Math.round(360 / aspectRatio),
  })
  const [imgSize, setImgSize] = useState<{ w: number; h: number } | null>(null)
  const [zoom, setZoom] = useState<number>(1)
  const [offset, setOffset] = useState<{ x: number; y: number }>({ x: 0, y: 0 })
  const [isDragging, setIsDragging] = useState<boolean>(false)
  const [rendering, setRendering] = useState<boolean>(false)
  const [localError, setLocalError] = useState<string | null>(null)

  useEffect(() => {
    return () => {
      URL.revokeObjectURL(previewUrl)
    }
  }, [previewUrl])

  useEffect(() => {
    const el = frameRef.current
    if (!el) return

    const updateSize = () => {
      const w = el.clientWidth
      const h = el.clientHeight
      if (w > 0 && h > 0) setFrameSize({ w, h })
    }
    updateSize()

    if (typeof ResizeObserver === 'function') {
      const observer = new ResizeObserver(updateSize)
      observer.observe(el)
      return () => observer.disconnect()
    }
  }, [])

  const coverScale = imgSize ? Math.max(frameSize.w / imgSize.w, frameSize.h / imgSize.h) : 1
  const containScale = imgSize ? Math.min(frameSize.w / imgSize.w, frameSize.h / imgSize.h) : 1
  const fitZoom = coverScale > 0 ? containScale / coverScale : 1
  const minZoom = Math.min(0.8, fitZoom)
  const maxZoom = 3

  const clampOffset = useCallback(
    (x: number, y: number, targetZoom: number): { x: number; y: number } => {
      if (!imgSize) return { x: 0, y: 0 }
      const drawnW = imgSize.w * coverScale * targetZoom
      const drawnH = imgSize.h * coverScale * targetZoom
      const maxX = Math.abs(drawnW - frameSize.w) / 2
      const maxY = Math.abs(drawnH - frameSize.h) / 2
      return {
        x: Math.max(-maxX, Math.min(maxX, x)),
        y: Math.max(-maxY, Math.min(maxY, y)),
      }
    },
    [coverScale, frameSize.h, frameSize.w, imgSize],
  )

  const handleZoomChange = (nextZoom: number) => {
    const clampedZoom = Math.max(minZoom, Math.min(maxZoom, nextZoom))
    setZoom(clampedZoom)
    setOffset((prev) => clampOffset(prev.x, prev.y, clampedZoom))
  }

  const handlePointerDown = (e: PointerEvent<HTMLDivElement>) => {
    if (!imgSize || busy || rendering) return
    e.currentTarget.setPointerCapture(e.pointerId)
    dragStartRef.current = {
      pointerId: e.pointerId,
      startX: e.clientX,
      startY: e.clientY,
      origX: offset.x,
      origY: offset.y,
    }
    setIsDragging(true)
  }

  const handlePointerMove = (e: PointerEvent<HTMLDivElement>) => {
    const drag = dragStartRef.current
    if (!drag || drag.pointerId !== e.pointerId) return
    const dx = e.clientX - drag.startX
    const dy = e.clientY - drag.startY
    setOffset(clampOffset(drag.origX + dx, drag.origY + dy, zoom))
  }

  const endDrag = (e: PointerEvent<HTMLDivElement>) => {
    const drag = dragStartRef.current
    if (!drag || drag.pointerId !== e.pointerId) return
    if (e.currentTarget.hasPointerCapture(e.pointerId)) {
      e.currentTarget.releasePointerCapture(e.pointerId)
    }
    dragStartRef.current = null
    setIsDragging(false)
  }

  const handleConfirm = async () => {
    if (!imgSize || busy || rendering) return
    setRendering(true)
    setLocalError(null)
    try {
      const framedFile = await renderFramedImage({
        file,
        frameWidth: frameSize.w,
        frameHeight: frameSize.h,
        coverScale,
        zoom,
        offsetX: offset.x,
        offsetY: offset.y,
        maxOutputWidth: aspectRatio === 1 ? 1200 : 1600,
        backgroundColor: aspectRatio === 1 ? '#ffffff' : '#1e3a8a',
      })
      await onConfirm(framedFile)
    } catch (err) {
      setLocalError(err instanceof Error ? err.message : 'Gagal memproses posisi gambar.')
    } finally {
      setRendering(false)
    }
  }

  const drawnW = imgSize ? imgSize.w * coverScale * zoom : frameSize.w
  const drawnH = imgSize ? imgSize.h * coverScale * zoom : frameSize.h
  const isBusy = busy || rendering

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4"
      role="dialog"
      aria-modal="true"
      aria-label={title}
    >
      <div className="w-full max-w-md overflow-hidden rounded-2xl border border-cream-darker bg-white shadow-glow">
        <div className="flex items-center justify-between border-b border-cream-darker px-4 py-3">
          <div className="flex items-center gap-2 text-navy">
            <Move className="h-4 w-4" />
            <h3 className="text-sm font-bold">{title}</h3>
          </div>
          <button
            type="button"
            onClick={onCancel}
            disabled={isBusy}
            aria-label="Tutup"
            className="rounded-full p-1 text-ink-muted hover:bg-cream-dark disabled:opacity-50"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <div className="p-4">
          <div className="flex justify-center">
            <div
              ref={frameRef}
              onPointerDown={handlePointerDown}
              onPointerMove={handlePointerMove}
              onPointerUp={endDrag}
              onPointerCancel={endDrag}
              style={aspectRatio === 1 ? undefined : { aspectRatio: String(aspectRatio) }}
              className={`relative touch-none select-none overflow-hidden rounded-xl border-2 border-navy/30 shadow-inner cursor-grab active:cursor-grabbing ${
                aspectRatio === 1
                  ? 'h-[min(82vw,320px)] w-[min(82vw,320px)] bg-white'
                  : 'w-full max-w-[380px] bg-navy'
              }`}
            >
              {previewUrl && (
                <img
                  src={previewUrl}
                  alt="Pratinjau posisi gambar"
                  draggable={false}
                  onLoad={(e) => {
                    const target = e.currentTarget
                    if (target.naturalWidth > 0 && target.naturalHeight > 0) {
                      setImgSize({ w: target.naturalWidth, h: target.naturalHeight })
                    }
                  }}
                  style={{
                    width: `${drawnW}px`,
                    height: `${drawnH}px`,
                    left: '50%',
                    top: '50%',
                    transform: `translate(calc(-50% + ${offset.x}px), calc(-50% + ${offset.y}px))`,
                  }}
                  className="pointer-events-none absolute max-w-none select-none"
                />
              )}

              {/* Garis bantu 3x3 saat digeser */}
              {isDragging && (
                <div className="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3">
                  {Array.from({ length: 9 }).map((_, idx) => (
                    <div key={idx} className="border border-navy/25" />
                  ))}
                </div>
              )}

              {!imgSize && (
                <div className="absolute inset-0 flex items-center justify-center bg-cream-dark/40">
                  <Loader2 className="h-6 w-6 animate-spin text-navy" />
                </div>
              )}
            </div>
          </div>

          <p className="mt-2.5 text-center text-xs text-ink-muted">
            {aspectRatio === 1
              ? 'Geser gambar dengan jari/mouse agar posisi pas di kartu produk (1:1).'
              : 'Geser gambar dengan jari/mouse agar posisi pas di banner beranda.'}
          </p>

          {/* Preset cepat */}
          <div className="mt-3 flex flex-wrap items-center justify-center gap-2">
            <button
              type="button"
              disabled={!imgSize || isBusy}
              onClick={() => {
                setZoom(1)
                setOffset({ x: 0, y: 0 })
              }}
              className="inline-flex items-center gap-1 rounded-lg border border-cream-darker px-2.5 py-1.5 text-xs font-medium text-ink hover:bg-cream-dark disabled:opacity-50"
            >
              <Maximize2 className="h-3.5 w-3.5" />
              Penuh (Cover)
            </button>
            <button
              type="button"
              disabled={!imgSize || isBusy}
              onClick={() => {
                setZoom(fitZoom)
                setOffset({ x: 0, y: 0 })
              }}
              className="inline-flex items-center gap-1 rounded-lg border border-cream-darker px-2.5 py-1.5 text-xs font-medium text-ink hover:bg-cream-dark disabled:opacity-50"
            >
              <Minimize2 className="h-3.5 w-3.5" />
              Utuh (Fit)
            </button>
            <button
              type="button"
              disabled={!imgSize || isBusy}
              onClick={() => setOffset({ x: 0, y: 0 })}
              className="inline-flex items-center gap-1 rounded-lg border border-cream-darker px-2.5 py-1.5 text-xs font-medium text-ink hover:bg-cream-dark disabled:opacity-50"
            >
              <RotateCcw className="h-3.5 w-3.5" />
              Tengah
            </button>
          </div>

          {/* Kontrol zoom */}
          <div className="mt-3 flex items-center gap-2.5">
            <button
              type="button"
              disabled={!imgSize || isBusy || zoom <= minZoom}
              onClick={() => handleZoomChange(zoom - 0.1)}
              aria-label="Perkecil"
              className="rounded-md border border-cream-darker p-1.5 text-ink-muted hover:bg-cream-dark disabled:opacity-40"
            >
              <ZoomOut className="h-4 w-4" />
            </button>
            <input
              type="range"
              aria-label="Zoom gambar"
              min={minZoom}
              max={maxZoom}
              step={0.01}
              value={zoom}
              disabled={!imgSize || isBusy}
              onChange={(e) => handleZoomChange(Number(e.target.value))}
              className="h-1.5 flex-1 cursor-pointer accent-navy"
            />
            <button
              type="button"
              disabled={!imgSize || isBusy || zoom >= maxZoom}
              onClick={() => handleZoomChange(zoom + 0.1)}
              aria-label="Perbesar"
              className="rounded-md border border-cream-darker p-1.5 text-ink-muted hover:bg-cream-dark disabled:opacity-40"
            >
              <ZoomIn className="h-4 w-4" />
            </button>
          </div>

          {localError && <p className="mt-2 text-center text-xs font-medium text-red-600">{localError}</p>}
        </div>

        <div className="flex flex-wrap items-center justify-end gap-2 border-t border-cream-darker bg-cream/30 px-4 py-3">
          <button
            type="button"
            onClick={onCancel}
            disabled={isBusy}
            className="rounded-lg px-3 py-2 text-xs font-medium text-ink-muted hover:bg-cream-dark disabled:opacity-50"
          >
            Batal
          </button>
          {allowSkip && onSkip && (
            <button
              type="button"
              onClick={onSkip}
              disabled={isBusy}
              className="rounded-lg border border-cream-darker bg-white px-3 py-2 text-xs font-medium text-navy hover:bg-cream-dark disabled:opacity-50"
            >
              Upload Asli
            </button>
          )}
          <button
            type="button"
            onClick={() => void handleConfirm()}
            disabled={!imgSize || isBusy}
            className="inline-flex items-center gap-1.5 rounded-lg bg-navy px-4 py-2 text-xs font-semibold text-white transition hover:bg-navy-dark disabled:opacity-50"
          >
            {isBusy && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
            {confirmLabel}
          </button>
        </div>
      </div>
    </div>
  )
}
