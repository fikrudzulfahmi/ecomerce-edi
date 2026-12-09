export const MAX_IMAGE_BYTES = 500_000
export const TARGET_IMAGE_BYTES = 430_000

const INITIAL_MAX_DIMENSION = 1600
const DIMENSION_STEPS = [1600, 1280, 1024, 800, 640, 480] as const
const MAX_QUALITY = 0.85
const MIN_QUALITY = 0.6

export interface CompressedImageResult {
  file: File
  originalSize: number
  compressedSize: number
  width: number
  height: number
}

export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  const kb = bytes / 1024
  if (kb < 1024) return `${Math.round(kb)} KB`
  return `${(kb / 1024).toFixed(1)} MB`
}

let cachedWebpSupport: Promise<boolean> | null = null

function supportsWebpExport(): Promise<boolean> {
  if (cachedWebpSupport) return cachedWebpSupport

  cachedWebpSupport = new Promise<boolean>((resolve) => {
    const canvas = document.createElement('canvas')
    canvas.width = 1
    canvas.height = 1
    if (!canvas.toBlob) {
      resolve(false)
      return
    }
    canvas.toBlob(
      (blob) => {
        resolve(blob?.type === 'image/webp')
      },
      'image/webp',
      0.85,
    )
  })

  return cachedWebpSupport
}

interface DecodedImage {
  source: CanvasImageSource
  width: number
  height: number
  cleanup: () => void
}

async function decodeImage(file: File): Promise<DecodedImage> {
  if (typeof createImageBitmap === 'function') {
    try {
      const bitmap = await createImageBitmap(file)
      return {
        source: bitmap,
        width: bitmap.width,
        height: bitmap.height,
        cleanup: () => bitmap.close(),
      }
    } catch {
      // Fallback to HTMLImageElement if createImageBitmap fails on a specific format
    }
  }

  return new Promise<DecodedImage>((resolve, reject) => {
    const objectUrl = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      resolve({
        source: img,
        width: img.naturalWidth,
        height: img.naturalHeight,
        cleanup: () => URL.revokeObjectURL(objectUrl),
      })
    }
    img.onerror = () => {
      URL.revokeObjectURL(objectUrl)
      reject(new Error('File bukan gambar yang valid atau tidak didukung browser.'))
    }
    img.src = objectUrl
  })
}

function fitDimensions(width: number, height: number, maxDimension: number): [number, number] {
  const longest = Math.max(width, height)
  if (longest <= maxDimension) return [width, height]
  const scale = maxDimension / longest
  return [Math.max(1, Math.round(width * scale)), Math.max(1, Math.round(height * scale))]
}

function renderSteppedCanvas(
  source: CanvasImageSource,
  srcWidth: number,
  srcHeight: number,
  targetWidth: number,
  targetHeight: number,
  preserveAlpha: boolean,
): HTMLCanvasElement {
  let currentSource: CanvasImageSource = source
  let currentW = srcWidth
  let currentH = srcHeight
  let prevCanvas: HTMLCanvasElement | null = null

  // Stepped half-downscaling prevents aliasing when shrinking large photos > 2x
  while (currentW * 0.5 > targetWidth && currentH * 0.5 > targetHeight) {
    const nextW = Math.max(targetWidth, Math.round(currentW * 0.5))
    const nextH = Math.max(targetHeight, Math.round(currentH * 0.5))
    const stepCanvas = document.createElement('canvas')
    stepCanvas.width = nextW
    stepCanvas.height = nextH
    const stepCtx = stepCanvas.getContext('2d')
    if (!stepCtx) break

    stepCtx.imageSmoothingEnabled = true
    stepCtx.imageSmoothingQuality = 'high'
    stepCtx.drawImage(currentSource, 0, 0, nextW, nextH)

    if (prevCanvas) {
      prevCanvas.width = 0
      prevCanvas.height = 0
    }
    prevCanvas = stepCanvas
    currentSource = stepCanvas
    currentW = nextW
    currentH = nextH
  }

  const outCanvas = document.createElement('canvas')
  outCanvas.width = targetWidth
  outCanvas.height = targetHeight
  const ctx = outCanvas.getContext('2d')
  if (!ctx) {
    if (prevCanvas) {
      prevCanvas.width = 0
      prevCanvas.height = 0
    }
    throw new Error('Browser tidak mendukung pemrosesan kanvas gambar.')
  }

  if (!preserveAlpha) {
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, targetWidth, targetHeight)
  }

  ctx.imageSmoothingEnabled = true
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(currentSource, 0, 0, targetWidth, targetHeight)

  if (prevCanvas) {
    prevCanvas.width = 0
    prevCanvas.height = 0
  }

  return outCanvas
}

function canvasToBlob(canvas: HTMLCanvasElement, mime: string, quality: number): Promise<Blob> {
  return new Promise<Blob>((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (!blob) {
          reject(new Error('Gagal mengonversi gambar.'))
          return
        }
        resolve(blob)
      },
      mime,
      quality,
    )
  })
}

function replaceExtension(filename: string, ext: string): string {
  const clean = filename.trim() || 'product-image'
  const dot = clean.lastIndexOf('.')
  const stem = dot > 0 ? clean.slice(0, dot) : clean
  return `${stem}.${ext}`
}

export async function compressImage(file: File): Promise<CompressedImageResult> {
  if (!file.type.startsWith('image/')) {
    throw new Error('File harus berupa gambar (JPG, PNG, WebP, atau GIF).')
  }

  const decoded = await decodeImage(file)
  const { source, width: origWidth, height: origHeight, cleanup } = decoded

  try {
    const useWebp = await supportsWebpExport()
    const targetMime = useWebp ? 'image/webp' : 'image/jpeg'
    const targetExt = useWebp ? 'webp' : 'jpg'
    const maxOrigDim = Math.max(origWidth, origHeight)

    let chosenBlob: Blob | null = null
    let chosenWidth = origWidth
    let chosenHeight = origHeight

    for (const stepMaxDim of DIMENSION_STEPS) {
      if (stepMaxDim > maxOrigDim && stepMaxDim !== INITIAL_MAX_DIMENSION) {
        continue
      }

      const [targetW, targetH] = fitDimensions(origWidth, origHeight, stepMaxDim)
      const canvas = renderSteppedCanvas(source, origWidth, origHeight, targetW, targetH, useWebp)

      try {
        const highBlob = await canvasToBlob(canvas, targetMime, MAX_QUALITY)
        if (highBlob.size <= TARGET_IMAGE_BYTES) {
          chosenBlob = highBlob
          chosenWidth = targetW
          chosenHeight = targetH
          break
        }

        const lowBlob = await canvasToBlob(canvas, targetMime, MIN_QUALITY)
        if (lowBlob.size > MAX_IMAGE_BYTES) {
          // Step down dimensions rather than crushing quality below MIN_QUALITY
          continue
        }

        let bestBlob = highBlob.size <= MAX_IMAGE_BYTES ? highBlob : lowBlob
        let low = MIN_QUALITY
        let high = MAX_QUALITY

        for (let i = 0; i < 5; i++) {
          const mid = (low + high) / 2
          const candidate = await canvasToBlob(canvas, targetMime, mid)
          if (candidate.size <= TARGET_IMAGE_BYTES) {
            bestBlob = candidate
            low = mid
          } else {
            if (candidate.size <= MAX_IMAGE_BYTES && bestBlob.size > MAX_IMAGE_BYTES) {
              bestBlob = candidate
            }
            high = mid
          }
        }

        chosenBlob = bestBlob
        chosenWidth = targetW
        chosenHeight = targetH
        break
      } finally {
        canvas.width = 0
        canvas.height = 0
      }
    }

    // Last-resort fallback for extreme noisy images
    if (!chosenBlob) {
      for (const fallbackDim of [480, 320]) {
        const [targetW, targetH] = fitDimensions(origWidth, origHeight, fallbackDim)
        const canvas = renderSteppedCanvas(source, origWidth, origHeight, targetW, targetH, useWebp)
        try {
          for (let q = 0.55; q >= 0.35; q -= 0.05) {
            const candidate = await canvasToBlob(canvas, targetMime, Number(q.toFixed(2)))
            if (candidate.size <= MAX_IMAGE_BYTES) {
              chosenBlob = candidate
              chosenWidth = targetW
              chosenHeight = targetH
              break
            }
          }
          if (chosenBlob) break
        } finally {
          canvas.width = 0
          canvas.height = 0
        }
      }
    }

    if (!chosenBlob) {
      throw new Error('Gambar gagal dikompres di bawah 500 KB.')
    }

    // Never bloat an already-compact WebP/JPEG within max dimensions
    const alreadyCompactType = file.type === 'image/webp' || file.type === 'image/jpeg'
    if (
      alreadyCompactType &&
      file.size <= MAX_IMAGE_BYTES &&
      maxOrigDim <= INITIAL_MAX_DIMENSION &&
      chosenBlob.size >= file.size
    ) {
      return {
        file,
        originalSize: file.size,
        compressedSize: file.size,
        width: origWidth,
        height: origHeight,
      }
    }

    const compressedFile = new File([chosenBlob], replaceExtension(file.name, targetExt), {
      type: targetMime,
      lastModified: Date.now(),
    })

    return {
      file: compressedFile,
      originalSize: file.size,
      compressedSize: compressedFile.size,
      width: chosenWidth,
      height: chosenHeight,
    }
  } finally {
    cleanup()
  }
}

export interface FramedImageParams {
  file: File
  frameWidth: number
  frameHeight: number
  coverScale: number
  zoom: number
  offsetX: number
  offsetY: number
  maxOutputWidth?: number
  backgroundColor?: string
}

export async function renderFramedImage({
  file,
  frameWidth,
  frameHeight,
  coverScale,
  zoom,
  offsetX,
  offsetY,
  maxOutputWidth = 1600,
  backgroundColor = '#ffffff',
}: FramedImageParams): Promise<File> {
  const decoded = await decodeImage(file)
  const { source, width: origWidth, height: origHeight, cleanup } = decoded

  try {
    const safeW = Math.max(1, frameWidth)
    const safeH = Math.max(1, frameHeight)
    const safeScale = Math.max(0.0001, coverScale * zoom)
    const targetMinWidth = safeW === safeH ? 800 : 1200
    const outputWidth = Math.min(maxOutputWidth, Math.max(targetMinWidth, Math.round(safeW / safeScale)))
    const outputHeight = Math.max(1, Math.round(outputWidth * (safeH / safeW)))
    const ratio = outputWidth / safeW

    const canvas = document.createElement('canvas')
    canvas.width = outputWidth
    canvas.height = outputHeight
    const ctx = canvas.getContext('2d')
    if (!ctx) {
      throw new Error('Browser tidak mendukung pemrosesan kanvas gambar.')
    }

    try {
      ctx.fillStyle = backgroundColor
      ctx.fillRect(0, 0, outputWidth, outputHeight)

      const drawW = origWidth * coverScale * zoom * ratio
      const drawH = origHeight * coverScale * zoom * ratio
      const drawX = (outputWidth - drawW) / 2 + offsetX * ratio
      const drawY = (outputHeight - drawH) / 2 + offsetY * ratio

      ctx.imageSmoothingEnabled = true
      ctx.imageSmoothingQuality = 'high'
      ctx.drawImage(source, drawX, drawY, drawW, drawH)

      const blob = await canvasToBlob(canvas, 'image/png', 1)
      return new File([blob], replaceExtension(file.name, 'png'), {
        type: 'image/png',
        lastModified: Date.now(),
      })
    } finally {
      canvas.width = 0
      canvas.height = 0
    }
  } finally {
    cleanup()
  }
}

export interface FramedSquareParams {
  file: File
  frameSize: number
  coverScale: number
  zoom: number
  offsetX: number
  offsetY: number
  backgroundColor?: string
}

export async function renderFramedSquareImage({
  file,
  frameSize,
  coverScale,
  zoom,
  offsetX,
  offsetY,
  backgroundColor = '#ffffff',
}: FramedSquareParams): Promise<File> {
  return renderFramedImage({
    file,
    frameWidth: frameSize,
    frameHeight: frameSize,
    coverScale,
    zoom,
    offsetX,
    offsetY,
    maxOutputWidth: 1200,
    backgroundColor,
  })
}
