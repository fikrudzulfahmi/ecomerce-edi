import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  BookOpen,
  ChevronLeft,
  ChevronRight,
  Gift,
  GraduationCap,
  Heart,
  PenTool,
  Sparkles,
  Star,
} from 'lucide-react'
import { fetchBanners } from '../../api/banners'
import type { Banner } from '../../lib/types'
import { BannerSubtitle } from './BannerSubtitle'

function HeroArt() {
  return (
    <div className="pointer-events-none absolute inset-y-0 right-0 hidden w-[42%] items-center justify-center md:flex">
      <div className="relative h-72 w-72">
        {/* concentric rings */}
        <div className="absolute inset-0 rounded-full border-2 border-white/15" />
        <div className="absolute inset-6 rounded-full border-2 border-white/20" />
        <div className="absolute inset-[4.25rem] rounded-full bg-white/15 backdrop-blur" />
        {/* book centered */}
        <div className="absolute inset-0 flex items-center justify-center">
          <BookOpen className="h-12 w-12 text-white" />
        </div>

        {/* floating accents orbiting the ring */}
        <PenTool
          className="animate-float absolute -right-1 top-5 h-9 w-9 rotate-12 text-orange-light"
          style={{ animationDelay: '0s' }}
        />
        <Gift
          className="animate-float absolute -left-3 top-14 h-11 w-11 -rotate-6 text-orange"
          style={{ animationDelay: '0.5s' }}
        />
        <GraduationCap
          className="animate-float absolute -bottom-1 right-12 h-9 w-9 -rotate-12 text-white/80"
          style={{ animationDelay: '1s' }}
        />
        <Star
          className="animate-float absolute -top-1 left-10 h-5 w-5 fill-orange-light text-orange-light"
          style={{ animationDelay: '1.5s' }}
        />
        <Sparkles
          className="animate-float absolute -right-2 bottom-12 h-5 w-5 text-white/60"
          style={{ animationDelay: '2s' }}
        />
        <Heart
          className="animate-float absolute bottom-[-1.5rem] left-16 h-6 w-6 rotate-6 text-white/50"
          style={{ animationDelay: '0.8s' }}
        />
      </div>
    </div>
  )
}

function FallbackBanner() {
  return (
    <section className="relative mt-2 overflow-hidden rounded-2xl bg-gradient-to-br from-navy via-navy to-navy-light text-white shadow-glow">
      <HeroArt />
      <div className="relative px-6 py-12 md:px-14 md:py-20">
        <span className="inline-block rounded-full bg-orange px-3 py-1 text-xs font-bold uppercase tracking-wide">
          Promo Spesial
        </span>
        <h1 className="mt-4 text-3xl font-bold leading-tight text-white md:text-5xl">
          Temukan Buku Favoritmu
        </h1>
        <p className="mt-3 max-w-lg text-sm text-white/85 md:text-base">
          Novel, buku agama, referensi, alat tulis, dan merchandise — semua di satu tempat.
        </p>
        <Link
          to="/products"
          className="mt-6 inline-block rounded-full bg-orange px-7 py-3 font-semibold text-white shadow-lg shadow-orange/30 transition hover:bg-orange-dark"
        >
          Jelajahi Katalog
        </Link>
      </div>
    </section>
  )
}

export function HeroSlideshow() {
  const [banners, setBanners] = useState<Banner[]>([])
  const [index, setIndex] = useState(0)
  const [paused, setPaused] = useState(false)

  useEffect(() => {
    fetchBanners().then(setBanners).catch(() => {})
  }, [])

  useEffect(() => {
    if (banners.length <= 1 || paused) return
    const t = setInterval(() => setIndex((i) => (i + 1) % banners.length), 5000)
    return () => clearInterval(t)
  }, [banners.length, paused])

  if (banners.length === 0) {
    return <FallbackBanner />
  }

  const banner = banners[index]

  return (
    <section
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      className="relative mt-2 overflow-hidden rounded-2xl bg-gradient-to-br from-navy via-navy to-navy-light text-white shadow-glow"
    >
      {banner.image ? (
        <img
          src={banner.image}
          alt=""
          className="absolute inset-0 h-full w-full object-cover opacity-40"
        />
      ) : (
        <HeroArt />
      )}
      <div className="relative px-6 py-12 md:px-14 md:py-20">
        {banner.title && (
          <h1 className="text-3xl font-bold leading-tight text-white md:text-5xl">{banner.title}</h1>
        )}
        {banner.subtitle && (
          <BannerSubtitle
            text={banner.subtitle}
            className="mt-3 max-w-lg text-sm leading-relaxed text-white/90 md:text-base"
          />
        )}
        {banner.link && (
          <Link
            to={banner.link}
            className="mt-6 inline-block rounded-full bg-orange px-7 py-3 font-semibold text-white shadow-lg shadow-orange/30 transition hover:bg-orange-dark"
          >
            Lihat Promo
          </Link>
        )}
      </div>

      {banners.length > 1 && (
        <>
          <button
            onClick={() => setIndex((index - 1 + banners.length) % banners.length)}
            className="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/20 p-2 transition hover:bg-white/30"
            aria-label="Sebelumnya"
          >
            <ChevronLeft className="h-5 w-5" />
          </button>
          <button
            onClick={() => setIndex((index + 1) % banners.length)}
            className="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/20 p-2 transition hover:bg-white/30"
            aria-label="Berikutnya"
          >
            <ChevronRight className="h-5 w-5" />
          </button>
          <div className="absolute bottom-4 left-1/2 flex -translate-x-1/2 gap-2">
            {banners.map((b, i) => (
              <button
                key={b.id}
                onClick={() => setIndex(i)}
                className={`h-2 rounded-full transition-all ${i === index ? 'w-6 bg-orange' : 'w-2 bg-white/50'}`}
                aria-label={`Slide ${i + 1}`}
              />
            ))}
          </div>
        </>
      )}
    </section>
  )
}
