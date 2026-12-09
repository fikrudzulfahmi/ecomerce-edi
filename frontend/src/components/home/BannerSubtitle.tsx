import { Fragment, useEffect, useRef, useState, type MouseEvent } from 'react'
import { Check, Copy } from 'lucide-react'

const TOKEN_REGEX = /(`[^`\n]+`|\*\*[^*\n]+\*\*|__[^_\n]+__|\*[^*\n]+\*)/g

function CopyablePromoBadge({ code }: { code: string }) {
  const [copied, setCopied] = useState(false)
  const timerRef = useRef<number | null>(null)

  useEffect(() => {
    return () => {
      if (timerRef.current !== null) {
        window.clearTimeout(timerRef.current)
      }
    }
  }, [])

  const handleCopy = async (e: MouseEvent<HTMLButtonElement>) => {
    e.preventDefault()
    e.stopPropagation()

    let ok = false
    if (navigator.clipboard?.writeText) {
      try {
        await navigator.clipboard.writeText(code)
        ok = true
      } catch {
        ok = false
      }
    }

    if (!ok) {
      const textarea = document.createElement('textarea')
      textarea.value = code
      textarea.style.position = 'fixed'
      textarea.style.opacity = '0'
      document.body.appendChild(textarea)
      textarea.focus()
      textarea.select()
      try {
        ok = document.execCommand('copy')
      } catch {
        ok = false
      } finally {
        document.body.removeChild(textarea)
      }
    }

    if (ok) {
      setCopied(true)
      if (timerRef.current !== null) {
        window.clearTimeout(timerRef.current)
      }
      timerRef.current = window.setTimeout(() => setCopied(false), 2000)
    }
  }

  return (
    <button
      type="button"
      onClick={(e) => void handleCopy(e)}
      title={`Salin kode ${code}`}
      className={`mx-0.5 inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 align-baseline font-mono text-xs font-bold tracking-wide shadow-sm transition active:scale-95 md:text-sm ${
        copied
          ? 'border-green-300 bg-green-500 text-white'
          : 'border-orange-light bg-orange text-white hover:bg-orange-dark'
      }`}
    >
      <span>{copied ? 'Tersalin!' : code}</span>
      {copied ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
    </button>
  )
}

function renderFormattedLine(line: string, lineIndex: number) {
  const parts = line.split(TOKEN_REGEX)

  return parts.map((part, idx) => {
    if (!part) return null
    const key = `${lineIndex}-${idx}`

    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) {
      return <CopyablePromoBadge key={key} code={part.slice(1, -1)} />
    }
    if (part.startsWith('**') && part.endsWith('**') && part.length > 4) {
      return (
        <strong key={key} className="font-bold text-white">
          {part.slice(2, -2)}
        </strong>
      )
    }
    if (part.startsWith('__') && part.endsWith('__') && part.length > 4) {
      return (
        <span key={key} className="underline decoration-orange-light underline-offset-4">
          {part.slice(2, -2)}
        </span>
      )
    }
    if (part.startsWith('*') && part.endsWith('*') && part.length > 2) {
      return (
        <em key={key} className="italic">
          {part.slice(1, -1)}
        </em>
      )
    }

    return <Fragment key={key}>{part}</Fragment>
  })
}

export function BannerSubtitle({ text, className = '' }: { text: string; className?: string }) {
  const lines = text.split('\n')

  return (
    <div className={className}>
      {lines.map((line, i) => (
        <Fragment key={i}>
          {i > 0 && <br />}
          {renderFormattedLine(line, i)}
        </Fragment>
      ))}
    </div>
  )
}
